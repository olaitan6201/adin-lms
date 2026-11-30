import { expect, test, type Page } from '@playwright/test';
import { signInTo } from './officer-login';
import { verifyNarrowHierarchy, verifyOversight } from './structure-layout-assertions';
import { card, verifyHealthCard, verifyMergedProgrammeRegister, verifyStaleDepartmentMove } from './structure-register-assertions';
import { verifyInheritedScopeNote, verifyPrototypePanels } from './structure-register-accessibility';
import { verifySharedRegisterImport } from './structure-register-import-assertions';
import { structureSpreadsheet } from './structure-spreadsheet';

const structureUrl = '/admin/structure';
const addUnitLabel = 'Add faculty or department';

test('structure desk ships the four prototype panels and persists every edit', async ({ page }, info) => {
    test.setTimeout(115_000);
    const suffix = info.project.name;
    const title = suffix === 'phone' ? `Faculty${'X'.repeat(184)}` : `Faculty ${suffix}`;
    const faculty = `FAC-${suffix}`;
    const department = `DEP-${suffix}`;
    const annex = `DEP2-${suffix}`;
    const unitTrigger = page.getByRole('button', { name: addUnitLabel, exact: true });
    const dialog = page.getByRole('dialog');
    await page.goto(structureUrl);
    await expect(page).toHaveURL(/\/login$/);
    await signInTo(page, `structure-${suffix}`, /\/admin\/overview$/);
    await page.goto(structureUrl);
    await expect(page.getByRole('heading', { name: 'Academic structure', exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('banner').getByText('Academic structure')).toBeVisible();
    await expect(page.getByRole('main')).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(info.project.use.viewport!.width);
    if (suffix === 'phone') {
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
    }
    await expect(page.getByRole('navigation', { name: 'Primary' }).getByRole('link', { name: 'Academic structure' }))
        .toHaveAttribute('aria-current', 'page');
    if (suffix === 'phone') {
        await page.keyboard.press('Escape');
        await verifyNarrowHierarchy(page);
    }
    await verifyPrototypePanels(page);
    await verifyInheritedScopeNote(page);
    await verifyHealthCard(page);
    await expect(card(page, 'Programmes').getByText(/^Programme register across the \d+ faculties$/)).toBeVisible();

    const leadership = card(page, 'Structure health').getByText(/\d+ of \d+ departments covered/);
    const previousDepartments = Number((await leadership.textContent())?.match(/of (\d+) departments/)?.[1]);
    const importTrigger = page.getByRole('button', { name: 'Import structure' });
    const file = dialog.getByLabel(/structure file/i);
    await importTrigger.press('Enter');
    await file.setInputFiles({
        name: 'structure.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from(`Identifier,Parent,Label,Kind\n${faculty},,${title},faculty\n${department},${faculty},Units ${suffix},department\nBAD-${suffix},missing,Nowhere ${suffix},programme\n`),
    });
    await dialog.getByRole('button', { name: 'Read columns' }).click();
    await dialog.getByLabel('Record type').selectOption('3');
    await dialog.getByRole('combobox', { name: 'Code', exact: true }).selectOption('0');
    await dialog.getByRole('combobox', { name: 'Name', exact: true }).selectOption('2');
    await dialog.getByLabel('Parent code').selectOption('1');
    await dialog.getByRole('button', { name: 'Preview import' }).click();
    await expect(dialog.getByText('Row 4: Parent code was not found.')).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Confirm import' })).toHaveCount(0);
    await file.setInputFiles(structureSpreadsheet([
        ['kind', 'code', 'name', 'parent_code'],
        ['faculty', faculty, title, ''],
        ['department', department, `Units ${suffix}`, faculty],
    ], suffix === 'phone'));
    await dialog.getByRole('button', { name: 'Read columns' }).click();
    await dialog.getByRole('button', { name: 'Preview import' }).click();
    await expect(dialog.getByText(/2 to add.*Nothing saved yet/)).toBeVisible();
    await dialog.getByRole('button', { name: 'Confirm import' }).click();
    await expect(page.getByRole('status').filter({ hasText: '2 structure records added.' })).toBeVisible();
    await expect(importTrigger).toBeFocused();
    await expect(page.getByRole('heading', { name: new RegExp(title) })).toBeVisible();
    await expect(leadership).toContainText(`of ${previousDepartments + 1} departments covered`);
    await verifyOversight(page, title, suffix);
    await verifySharedRegisterImport(page, suffix, department, info.outputPath('structure-merged-register.png'));

    await unitTrigger.click();
    await dialog.getByLabel('Type').selectOption('departments');
    await dialog.getByLabel('Name', { exact: true }).fill('Duplicate department');
    await dialog.getByLabel('Code', { exact: true }).fill(department);
    await dialog.getByRole('combobox', { name: 'Parent faculty' }).selectOption({ label: title });
    await dialog.getByRole('button', { name: 'Add department' }).click();
    const summary = dialog.getByRole('group', { name: 'Check your entries' });
    await expect(summary).toContainText('already been taken');
    await expect(summary).toBeFocused();
    await expect(dialog.getByLabel('Code', { exact: true })).toHaveValue(department);
    await page.keyboard.press('Escape');
    await expect(unitTrigger).toBeFocused();

    await unitTrigger.press('Enter');
    await dialog.getByLabel('Type').selectOption('departments');
    await dialog.getByLabel('Name', { exact: true }).fill(`Annex ${suffix}`);
    await dialog.getByLabel('Code', { exact: true }).fill(annex);
    await dialog.getByRole('combobox', { name: 'Parent faculty' }).selectOption({ label: title });
    await dialog.getByRole('button', { name: 'Add department' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(unitTrigger).toBeFocused();
    await page.reload();
    await expect(page.getByRole('listitem').filter({ hasText: `Annex ${suffix}` })).toContainText(annex);
    await verifyMergedProgrammeRegister(page, suffix, `Units ${suffix}`, info.outputPath('merged-programme-register.png'));
    await verifyStaleDepartmentMove(page, suffix, title, `Annex ${suffix}`);
    await addSession(page, suffix);
});

async function addSession(page: Page, suffix: string) {
    const dialog = page.getByRole('dialog');
    const sessions = card(page, 'Academic sessions and semesters');
    await sessions.getByRole('button', { name: 'Add session', exact: true }).click();
    await dialog.getByLabel('Session label').fill(`Calendar ${suffix}`);
    await dialog.getByLabel('Resumption date').fill('2028-01-10');
    await dialog.getByLabel('Session end').fill('2028-12-20');
    await dialog.getByRole('button', { name: 'Add session', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    const session = page.getByRole('row').filter({ hasText: `Calendar ${suffix}` });
    await expect(session).toContainText('None recorded');
    await session.getByRole('button', { name: `Manage Calendar ${suffix}` }).click();
    await expect(dialog.getByRole('heading', { name: `Calendar ${suffix} session settings` })).toBeVisible();
    await expect(dialog.getByText('Roster imports and result publication are scoped to the active session.'))
        .toBeVisible();
    await expect(dialog.getByLabel('Resumption date')).toHaveValue('2028-01-10');
    await dialog.getByLabel('Session label').fill(`Corrected ${suffix}`);
    await dialog.getByRole('button', { name: 'Save changes' }).click();
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole('row').filter({ hasText: `Corrected ${suffix}` })).toContainText('None recorded');
}
