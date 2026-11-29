import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

// The seeded institutional administrator holds every office-desk gate, so one identity drives both viewport projects.
test.describe.configure({ timeout: 90_000 });

const DEMO_OFFERING = 'DEMO-CSC101-2026-1';

async function signIn(page: Page, project: string) {
    await loginAs(page, `structure-${project}`);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

async function readDesk(page: Page, path: string, heading: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { name: heading, exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('the delivery links desk selects a published offering and reads its teaching revision', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery-links', 'Delivery links');
    await expect(page.getByRole('heading', { name: 'Published offerings' })).toBeVisible();

    await page.getByRole('link', { name: new RegExp(DEMO_OFFERING) }).first().click();
    await expect(page).toHaveURL(new RegExp(`/admin/delivery-links/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$`));
    await expect(page.getByRole('heading', { name: DEMO_OFFERING, exact: true })).toBeVisible();
    const state = page.getByRole('button', { name: 'Confirm delivery link' })
        .or(page.getByText('All matching approved requirements are linked.'))
        .or(page.getByText('No approved requirements match this offering.'));
    await expect(state.first()).toBeVisible();

    await page.getByRole('link', { name: 'Back to published offerings' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Delivery links', exact: true, level: 1 })).toBeVisible();
});

test('each administration alias lands on the screen that owns the record', async ({ page }, info) => {
    const aliases: [string, RegExp][] = [
        ['/admin/reports', /\/reports$/],
        ['/admin/settings/notifications', /\/community\/notification-settings$/],
        ['/admin/curriculum', /\/admin\/academic-core$/],
    ];
    await signIn(page, info.project.name);
    for (const [alias, target] of aliases) {
        await page.goto(alias);
        await expect(page).toHaveURL(target);
        await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    }
});
