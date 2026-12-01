import { expect, type Locator, type Page } from '@playwright/test';

/** The four panels admin-structure.js renders, in document order. */
const shippedPanels = ['Institution hierarchy', 'Structure health', 'Programmes', 'Academic sessions and semesters'];

/** Panels the desk folded into those four; their headings must not come back. */
const mergedPanels = [
    'Legacy programme register',
    'Shared programmes',
    'Programme levels',
    'Specializations',
    'Academic pathways',
    'Semester windows',
];

export async function verifyPrototypePanels(page: Page) {
    for (const title of shippedPanels) {
        await expect(page.getByRole('heading', { name: title, exact: true, level: 2 })).toHaveCount(1);
    }

    for (const title of mergedPanels) {
        await expect(page.getByRole('heading', { name: title, exact: true })).toHaveCount(0);
    }
}

/** Grants are re-read on every request, so the sign-in delay claim must not return. */
export async function verifyInheritedScopeNote(page: Page) {
    const note = page.getByText('Oversight scopes are inherited: a dean sees every department in the faculty,');
    await expect(note).toBeVisible();
    await expect(note).toContainText('a head of department sees only their own department.');
    await expect(page.getByText('Scope changes take effect on the next login')).toHaveCount(0);
    await expect(page.getByText('not this structure register')).toHaveCount(0);
}

export async function verifyRegisterDrawerContrast(dialog: Locator, field = dialog.getByLabel('Code', { exact: true })) {
    await field.focus();
    const colors = await field.evaluate(input => {
        const submit = input.closest('form')!.querySelector('button[type="submit"]')!;
        const inputStyle = getComputedStyle(input);
        const submitStyle = getComputedStyle(submit);
        const surface = getComputedStyle(input.closest('dialog')!).backgroundColor;
        const context = document.createElement('canvas').getContext('2d')!;

        function luminance(color: string) {
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = Array.from(context.getImageData(0, 0, 1, 1).data).slice(0, 3).map(value => {
                const channel = value / 255;
                return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
            });

            return red * 0.2126 + green * 0.7152 + blue * 0.0722;
        }

        function contrast(foreground: string, background: string) {
            const light = luminance(foreground);
            const dark = luminance(background);

            return (Math.max(light, dark) + 0.05) / (Math.min(light, dark) + 0.05);
        }

        return {
            submit: contrast(submitStyle.color, submitStyle.backgroundColor),
            border: contrast(inputStyle.borderTopColor, surface),
            ring: contrast(inputStyle.outlineColor, surface),
            outline: parseFloat(inputStyle.outlineWidth),
        };
    });

    expect(colors.submit).toBeGreaterThanOrEqual(4.5);
    expect(colors.border).toBeGreaterThanOrEqual(3);
    expect(colors.ring).toBeGreaterThanOrEqual(3);
    expect(colors.outline).toBeGreaterThanOrEqual(2);
}

/** First and last control in a tab-wrapped drawer: Tab must not escape the panel. */
export async function verifyDrawerTabWrap(page: Page, dialog: Locator, first: Locator, last: Locator) {
    await first.focus();
    await page.keyboard.press('Shift+Tab');
    await expect(last).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(first).toBeFocused();
}

/** Header text on every scrollable table the desk ships stays legible on the card surface. */
export async function verifyTableHeaderContrast(page: Page) {
    const ratios = await page.locator('.table-scroll-region .tbl thead th').evaluateAll(headers => {
        const context = document.createElement('canvas').getContext('2d')!;

        function luminance(color: string) {
            context.clearRect(0, 0, 1, 1);
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = Array.from(context.getImageData(0, 0, 1, 1).data).map(value => {
                const channel = value / 255;
                return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
            });

            return red * 0.2126 + green * 0.7152 + blue * 0.0722;
        }

        return headers.map(header => {
            const foreground = luminance(getComputedStyle(header).color);
            const background = luminance(getComputedStyle(header.closest('.card')!).backgroundColor);

            return (Math.max(foreground, background) + 0.05) / (Math.min(foreground, background) + 0.05);
        });
    });

    expect(ratios.length).toBeGreaterThanOrEqual(10);
    expect(Math.min(...ratios)).toBeGreaterThanOrEqual(4.5);
}

/** The scrollable table region is reachable by keyboard and its clipped actions are not lost. */
export async function verifyTableKeyboardScroll(page: Page, region: string, opener: string) {
    const scroll = page.getByRole('region', { name: region, exact: true });
    const manage = scroll.getByRole('button', { name: /^Manage / }).first();
    const dialog = page.getByRole('dialog');
    const scrollable = await scroll.evaluate(element => element.scrollWidth > element.clientWidth);
    expect(scrollable).toBe(true);
    await page.getByRole('button', { name: opener, exact: true }).focus();
    await page.keyboard.press('Tab');
    await expect(scroll).toBeFocused();
    const clipped = await manage.evaluate(button => {
        const scroller = button.closest('[data-scroll]')!;
        return button.getBoundingClientRect().right > scroller.getBoundingClientRect().right;
    });
    expect(clipped).toBe(true);
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => scroll.evaluate(element => element.scrollLeft)).toBeGreaterThan(0);
    await page.keyboard.press('Tab');
    await expect(manage).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(dialog.getByRole('heading', { level: 2 })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(manage).toBeFocused();
}
