import { examDatabase } from './exam-fixture';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

// Only the super administrator role holds GrantsManage, which is what makes the access panel and its links render.
test.describe.configure({ timeout: 90_000 });

const admin = (project: string) => `privacy-${project}`;

type Account = { full_name: string; email: string; id: string };

/** Reads the account the directory is asked to find, so no assertion types an institutional reference from memory. */
function officer(): Account {
    const db = examDatabase();
    const account = db.prepare(`SELECT id, full_name, email FROM users
        WHERE email='exam-office@demo.example.test'`).get() as Account;
    db.close();

    return account;
}

async function signIn(page: Page, project: string) {
    await loginAs(page, admin(project));
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

/** The directory renders a table on wide screens and cards on narrow ones, so only one of the two is visible. */
function visible(page: Page, text: string) {
    return page.getByText(text).filter({ visible: true }).first();
}

async function search(page: Page, term: string) {
    const panel = page.getByRole('tabpanel', { name: /^Staff and administrators/ });
    // The workspace chrome carries its own aria-label="Search" trigger, so the desk control is scoped to its tab.
    await panel.getByLabel('Find by name or email').fill(term);
    await panel.getByRole('button', { name: 'Search', exact: true }).click();
}

async function openDirectory(page: Page, account: Account) {
    await page.goto('/accounts');
    await expect(page).toHaveURL(/\/admin\/people$/);
    await expect(page.getByRole('heading', { name: 'People and roles', exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await expect(page.getByRole('heading', { name: 'Staff and administrators' })).toBeVisible();
    await search(page, account.email);
}

test('the accounts alias lands on the directory and its searches read recorded accounts', async ({ page }, info) => {
    const account = officer();
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await expect(visible(page, account.full_name)).toBeVisible();
    await expect(visible(page, account.email)).toBeVisible();

    await search(page, 'nobody-matches-this-term');
    await expect(page.getByText('No accounts match')).toBeVisible();
    await page.getByRole('link', { name: 'Clear search' }).click();
    await expect(visible(page, account.full_name)).toBeVisible();

    await page.getByRole('tab', { name: 'Roles and permissions' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Permission matrix' })).toBeVisible();
    await expect(page.getByText('derived from the role catalogue')).toBeVisible();
});

test('the grant picker takes its reference from the server instead of a typed code', async ({ page }, info) => {
    const account = officer();
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await page.getByRole('link', { name: `Roles and permissions for ${account.full_name}` }).click();
    await expect(page).toHaveURL(new RegExp(`/accounts/${account.id}/access$`));
    await expect(page.getByRole('heading', { name: `${account.full_name}: roles and permissions`, level: 1 }))
        .toBeVisible();
    await expect(page.getByRole('heading', { name: 'Assigned permissions' })).toBeVisible();

    await page.locator('#assign-role').selectOption({ label: 'Lecturer' });
    const picker = page.getByLabel('Course offering');
    await expect(picker).toHaveAttribute('role', 'combobox');
    const endpoint = `/accounts/${account.id}/access/references/offering?q=DEMO-CSC101`;
    const body = await (await page.request.get(endpoint)).json() as { options: { value: string; label: string }[] };
    const target = body.options.find((option) => option.label.includes('DEMO-CSC101'));
    if (target === undefined) {
        throw new Error('The grant reference endpoint did not offer the seeded offering.');
    }
    await picker.fill('DEMO-CSC101');
    await page.getByRole('option').filter({ hasText: target.label }).first().click();
    await expect(page.locator('input[type=hidden][name=reference]')).toHaveValue(target.value);
    await expect(page.getByRole('button', { name: 'Grant role' })).toBeVisible();
});
