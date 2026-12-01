import { expect, test, type Page } from '@playwright/test';
import { signInTo } from './officer-login';
import { verifyNarrowHierarchy, verifyOversight } from './structure-layout-assertions';
import { card, verifyHealthCard } from './structure-register-assertions';
import {
    verifyInheritedScopeNote,
    verifyPrototypePanels,
    verifyTableHeaderContrast,
    verifyTableKeyboardScroll,
} from './structure-register-accessibility';

const structureUrl = '/admin/structure';
const faculty = 'Science and Computing';
const department = 'Computing';

/** The desk writes sessions and oversight scope only; every other record arrives through the platform. */
const withdrawnTriggers = [
    'Import structure',
    'Import shared register',
    'Add faculty or department',
    'Manage faculty',
    'Manage department',
    'Add programme',
];

test('structure desk ships the four prototype panels and writes sessions and scope only', async ({ page }, info) => {
    test.setTimeout(115_000);
    const suffix = info.project.name;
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

    for (const label of withdrawnTriggers) {
        await expect(page.getByRole('button', { name: new RegExp(`^${label}`) })).toHaveCount(0);
    }

    await verifyOversight(page, faculty, department);
    await verifyTableHeaderContrast(page);
    if (suffix === 'phone') {
        const viewport = page.viewportSize()!;
        await page.setViewportSize({ width: 320, height: viewport.height });
        await verifyTableKeyboardScroll(page, 'Academic sessions and semesters', 'Add session');
        await page.setViewportSize(viewport);
    }
    await addSession(page, suffix);
});

async function addSession(page: Parameters<typeof verifyOversight>[0], suffix: string) {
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
