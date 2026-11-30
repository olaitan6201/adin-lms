import { expect, type Locator, type Page } from '@playwright/test';
import { verifyTableHeaderContrast, verifyTableKeyboardScroll } from './structure-register-accessibility';

/** A desk card, so a dialog that repeats its button label never makes a locator ambiguous. */
export function card(page: Page, title: string): Locator {
    return page.locator('.card').filter({ has: page.getByRole('heading', { name: title, exact: true, level: 2 }) });
}

function programmeRow(page: Page, code: string) {
    return card(page, 'Programmes').getByRole('row').filter({ hasText: code });
}

async function addProgramme(target: Page, name: string, code: string, department: string) {
    await card(target, 'Programmes').getByRole('button', { name: 'Add programme', exact: true }).click();
    const dialog = target.getByRole('dialog');
    await dialog.getByLabel('Programme', { exact: true }).fill(name);
    await dialog.getByLabel('Code', { exact: true }).fill(code);
    await dialog.getByLabel('Department', { exact: true }).selectOption({ label: department });
    await dialog.getByRole('button', { name: 'Add programme', exact: true }).click();
    await expect(dialog).toHaveCount(0);
}

/** The health card keeps the three kv entries the prototype lists under its two checks. */
export async function verifyHealthCard(page: Page) {
    const health = card(page, 'Structure health');
    await expect(health.getByText('Levels defined')).toBeVisible();
    await expect(health.getByText('Semesters per session')).toBeVisible();
    await expect(health.getByText('Oversight scope rule')).toBeVisible();
    await expect(health.getByText('Dean = faculty, HoD = department')).toBeVisible();
}

/**
 * One code is one row. The shared register row imported by CSV carries its levels without a
 * department; adding a department programme of the same code merges them into a single row.
 */
export async function verifyMergedProgrammeRegister(page: Page, suffix: string, department: string, capture: string) {
    const code = `IMP-${suffix}`;
    const programme = card(page, 'Programmes').getByRole('button', { name: 'Add programme', exact: true });
    await card(page, 'Programmes').scrollIntoViewIfNeeded();
    await programme.press('Enter');
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Programme', { exact: true }).fill(`Department twin ${suffix}`);
    await dialog.getByLabel('Code', { exact: true }).fill(code);
    await dialog.getByLabel('Department', { exact: true }).selectOption({ label: department });
    await dialog.getByRole('button', { name: 'Add programme', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(programme).toBeFocused();
    await page.reload();
    const row = programmeRow(page, code);
    await expect(row).toHaveCount(1);
    await expect(row).toContainText(department);
    await expect(row).toContainText(`Imported level ${suffix}`);
    await expect(row).not.toContainText('Institution-wide');
    await verifyTableHeaderContrast(page);
    const viewport = page.viewportSize()!;
    if (suffix === 'phone') {
        await page.setViewportSize({ width: 320, height: viewport.height });
        await verifyTableKeyboardScroll(page, 'Academic sessions and semesters', 'Add session');
    }

    await card(page, 'Programmes').scrollIntoViewIfNeeded();
    await page.screenshot({ path: capture, animations: 'disabled' });
    await expect(await page.evaluate(() => document.documentElement.scrollWidth))
        .toBeLessThanOrEqual(page.viewportSize()!.width);
    await page.setViewportSize(viewport);
}

/**
 * Two tabs on one department: the other tab's programme makes this tab's faculty move invalid,
 * and the server refuses it instead of overwriting the record the form was opened against.
 */
export async function verifyStaleDepartmentMove(page: Page, suffix: string, faculty: string, department: string) {
    const manage = page.getByRole('button', { name: `Manage department ${department}`, exact: true });
    await manage.press('Enter');
    const dialog = page.getByRole('dialog');
    const parents = dialog.getByRole('combobox', { name: 'Parent faculty' });
    const original = await parents.inputValue();
    const labels = await parents.locator('option').allTextContents();
    const alternative = labels.find(label => label !== 'Select an option' && label !== faculty);
    expect(alternative).toBeDefined();
    await parents.selectOption({ label: alternative! });
    const moved = await parents.inputValue();
    const other = await page.context().newPage();
    try {
        await other.goto(page.url());
        await addProgramme(other, `Late ${suffix}`, `LATE-${suffix}`, department);
    } finally {
        await other.close();
    }

    await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
    const feedback = dialog.getByRole('group', { name: 'Check your entries' });
    await expect(feedback).toContainText('This department has linked programmes, courses, or specializations.');
    await expect(feedback).toBeFocused();
    await expect(parents).toHaveValue(moved);
    await page.keyboard.press('Escape');
    await expect(manage).toBeFocused();
    await page.reload();
    await page.getByRole('button', { name: `Manage department ${department}`, exact: true }).press('Enter');
    await expect(dialog.getByRole('combobox', { name: 'Parent faculty' })).toHaveValue(original);
    await page.keyboard.press('Escape');
}
