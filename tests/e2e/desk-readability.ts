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
}
