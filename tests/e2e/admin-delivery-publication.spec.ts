import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

// The seeded institutional administrator holds every office-desk gate, so one identity drives both viewport projects.
test.describe.configure({ timeout: 90_000 });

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

/** The desk stacks the allocation request queue above the register, so a state is read from its own card. */
function registerCard(page: Page) {
    return page.locator('section.card')
        .filter({ has: page.getByRole('heading', { name: 'Course offerings', exact: true }) });
}

// Publication is a decision, so a row action opens a modal the operator confirms or abandons.
test('the offering row offers only the publication transition the lifecycle admits', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    // A published row is offered the way back only, so the menu cannot suggest a refused transition.
    const row = registerCard(page).locator('tbody tr').first();
    await row.getByRole('button', { name: 'Actions', exact: true }).click();
    const menu = page.getByRole('menu');
    await expect(menu.getByRole('menuitem', { name: 'Publish', exact: true })).toHaveCount(0);
    await menu.getByRole('menuitem', { name: 'Unpublish', exact: true }).click();

    const modal = page.getByRole('dialog');
    await expect(modal.getByRole('heading', { name: 'Unpublish this offering', exact: true })).toBeVisible();
    await expect(modal.getByText(/Existing enrolments, submissions and results are kept/)).toBeVisible();
    await modal.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(modal).toBeHidden();

    await expect(row.getByText('Published', { exact: true })).toBeVisible();

    // A draft row is offered the way forward only, so neither state can be handed a refused transition.
    const draft = registerCard(page).locator('tbody tr').filter({ hasText: 'Draft' }).first();
    await draft.getByRole('button', { name: 'Actions', exact: true }).click();
    await expect(page.getByRole('menu').getByRole('menuitem', { name: 'Unpublish', exact: true })).toHaveCount(0);
    await expect(page.getByRole('menu').getByRole('menuitem', { name: 'Publish', exact: true })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('menu')).toHaveCount(0);
});
