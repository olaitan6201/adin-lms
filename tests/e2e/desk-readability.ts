import { expect, type Page } from '@playwright/test';

/**
 * The narrowest column a heading or its description may be left in while controls share its line.
 *
 * Below this a four-word title breaks into four lines and a sentence turns into a word column, which is what the
 * screen ledgers recorded as unreadable. The floor is a width rather than a line count so a genuinely short label
 * beside an action still passes.
 */
export const READABLE_COLUMN = 240;

/** A block is crushed when it wraps past two lines inside that column while something sits beside it. */
const MAX_LINES = 2;

/** WCAG 2.2's minimum target, and the square a pointer may be aimed through. */
const MIN_TARGET = 24;

/** The controls a person aims at, as opposed to the text they read. */
const CONTROL_SELECTOR = 'a[href], button, [role="button"], [role="tab"], summary, input[type="submit"], input[type="checkbox"], input[type="radio"], select';

type Crushed = { text: string; width: number; lines: number; beside: number };

/**
 * Reports every heading and paragraph the page showed next to a control that shares its line.
 *
 * A control that wrapped below is not a rival: the desk stacked itself, which is the readable outcome. Only a
 * control whose box starts to the right of the text's own column competes for the same width.
 */
export async function measureCrush(page: Page): Promise<Crushed[]> {
    const rows = await page.evaluate((floor: number) => {
        const content = document.querySelector('#portal-content') ?? document.body;
        const controls = Array.from(content.querySelectorAll<HTMLElement>('a, button')).map((el) => el.getBoundingClientRect());
        const crushed = [];

        for (const block of Array.from(content.querySelectorAll<HTMLElement>('h1, h2, h3, p'))) {
            const box = block.getBoundingClientRect();
            const lineHeight = Number.parseFloat(getComputedStyle(block).lineHeight) || 20;
            const text = (block.textContent ?? '').replace(/\s+/g, ' ').trim();

            if (box.width < 1 || text === '') {
                continue;
            }

            const beside = controls.filter((r) => r.width > 0 && r.left >= box.right - 1 && r.top < box.bottom && r.bottom > box.top).length;

            if (beside === 0 || box.width >= floor) {
                continue;
            }

            crushed.push({ text: text.slice(0, 40), width: Math.round(box.width), lines: Math.round(box.height / lineHeight), beside });
        }

        return crushed;
    }, READABLE_COLUMN);

    return rows;
}

/** Nothing the desk shows is squeezed into an unreadable column, and the page does not run past the viewport. */
export async function verifyReadableDesks(page: Page, desk: string) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${desk} overflows the viewport`).toBe(true);
    const measured = await page.evaluate(() => document.querySelectorAll('#portal-content h1, #portal-content h2, #portal-content h3, #portal-content p').length);
    expect(measured, `${desk} rendered no text block to measure`).toBeGreaterThan(4);

    for (const crush of await measureCrush(page)) {
        const unreadable = crush.lines > MAX_LINES;
        expect(unreadable, `${desk} crushes "${crush.text}" into ${crush.width}px × ${crush.lines} lines beside ${crush.beside} controls`).toBe(false);
    }

    for (const stray of await measureOffscreen(page)) {
        expect(false, `${desk} hides a tab stop ${stray.side} the viewport: "${stray.label}" at ${stray.left}px`).toBe(true);
    }

    const controls = await page.evaluate((selector: string) => (document.querySelector('#portal-content') ?? document.body)
        .querySelectorAll(selector).length, CONTROL_SELECTOR);
    expect(controls, `${desk} rendered no control to aim at`).toBeGreaterThan(0);

    for (const small of await measureTargets(page)) {
        expect(false, `${desk} offers a ${small.width}×${small.height}px target "${small.label}" with nothing to aim at beside it`).toBe(true);
    }
}

/**
 * Focusable controls the viewport cannot show and no scroller can reach.
 *
 * A wide table inside `overflow-x: auto` is a deliberate shelf: its off-screen columns arrive on a swipe. A tab
 * stop parked past the edge with no shelf to carry it is a trap — a keyboard user reaches it and sees nothing.
 */
export async function measureOffscreen(page: Page): Promise<{ label: string; side: string; left: number }[]> {
    return page.evaluate(() => {
        const content = document.querySelector('#portal-content') ?? document.body;
        const nodes = Array.from(content.querySelectorAll<HTMLElement>(
            'a[href], button, input, select, textarea, summary, [tabindex]:not([tabindex="-1"])'));
        const stray = [];

        for (const el of nodes) {
            const style = getComputedStyle(el);
            const box = el.getBoundingClientRect();

            if (style.display === 'none' || style.visibility === 'hidden'
                || box.width < 1 || box.height < 1) {
                continue;
            }

            if (box.right > 0 && box.left < innerWidth) {
                continue;
            }

            let shelf = el.parentElement;

            while (shelf) {
                const overflow = getComputedStyle(shelf).overflowX;

                if (overflow === 'auto' || overflow === 'scroll') {
                    break;
                }

                shelf = shelf.parentElement;
            }

            if (shelf) {
                continue;
            }

            stray.push({
                label: (el.getAttribute('aria-label') ?? el.textContent ?? el.tagName).replace(/\s+/g, ' ').trim().slice(0, 40),
                side: box.right <= 0 ? 'left of' : 'past',
                left: Math.round(box.left),
            });
        }

        return stray;
    });
}

/**
 * Targets smaller than WCAG's 24×24 minimum that are not rescued by the spacing exception.
 *
 * A small control is allowed when a 24×24 square centred on it holds no other target, because then a pointer can
 * still be aimed at it. Two cramped controls are not two acceptable ones, so the squares are compared pairwise.
 *
 * The square measured is the region a pointer is actually handed, not the glyph's own box — see `aimArea`.
 */
export async function measureTargets(page: Page): Promise<{ label: string; width: number; height: number }[]> {
    const boxes = await page.evaluate((selector: string) => {
        /**
         * A checkbox is drawn at 16px inside a row the browser toggles on click, so the labelled line is the target
         * region and the square alone would blame a desk for a control a person can aim at with room to spare.
         */
        const aimArea = (el: HTMLElement, own: DOMRect) => {
            const row = rowOf(el);

            if (row === null) {
                return own;
            }

            const line = row.getBoundingClientRect();

            return {
                left: Math.min(own.left, line.left),
                top: Math.min(own.top, line.top),
                right: Math.max(own.right, line.right),
                bottom: Math.max(own.bottom, line.bottom),
            };
        };

        /** The line whose text names this control, whether it wraps it or points at it by id. */
        const rowOf = (el: HTMLElement) => {
            const wrapped = el.closest('label');

            if (wrapped !== null) {
                return wrapped as HTMLElement;
            }

            if (el.id === '') {
                return null;
            }

            return document.querySelector<HTMLElement>(`label[for="${CSS.escape(el.id)}"]`);
        };

        const content = document.querySelector('#portal-content') ?? document.body;
        const nodes = Array.from(content.querySelectorAll<HTMLElement>(selector));

        return nodes.filter((el) => {
            const style = getComputedStyle(el);
            const box = el.getBoundingClientRect();

            return style.display !== 'none' && style.visibility !== 'hidden' && box.width > 0 && box.height > 0;
        }).map((el) => {
            const box = aimArea(el, el.getBoundingClientRect());
            const named = [el.getAttribute('aria-label'), el.textContent, rowOf(el)?.textContent, el.tagName]
                .map((part) => (part ?? '').replace(/\s+/g, ' ').trim())
                .find((part) => part !== '') ?? el.tagName;

            return {
                label: named.slice(0, 40),
                left: box.left,
                top: box.top,
                right: box.right,
                bottom: box.bottom,
            };
        });
    }, CONTROL_SELECTOR);

    const spot = (box: { left: number; top: number; right: number; bottom: number }) => ({
        left: (box.left + box.right) / 2 - MIN_TARGET / 2,
        top: (box.top + box.bottom) / 2 - MIN_TARGET / 2,
        right: (box.left + box.right) / 2 + MIN_TARGET / 2,
        bottom: (box.top + box.bottom) / 2 + MIN_TARGET / 2,
    });
    const overlaps = (a: Record<string, number>, b: Record<string, number>) =>
        a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;

    return boxes
        .filter((box) => box.right - box.left < MIN_TARGET || box.bottom - box.top < MIN_TARGET)
        .filter((box) => boxes.some((other) => other !== box && overlaps(spot(box), other)))
        .map((box) => ({ label: box.label, width: Math.round(box.right - box.left), height: Math.round(box.bottom - box.top) }));
}
