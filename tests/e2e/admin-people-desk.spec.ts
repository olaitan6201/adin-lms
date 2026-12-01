import { examDatabase } from './exam-fixture';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

// Only the super administrator role holds GrantsManage, which is what makes the details
// drawer show the grant ledger and its lookup-backed form.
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

/** The desk renders the register once for every viewport, so plain text lookups stay unique. */
async function search(page: Page, term: string) {
    const panel = page.getByRole('tabpanel', { name: /^Staff and administrators/ });
    await panel.getByLabel('Search staff').fill(term);
    await panel.getByLabel('Search staff').press('Enter');
}

async function openDirectory(page: Page, account: Account) {
    await page.goto('/admin/people');
    await expect(page).toHaveURL(/\/admin\/people$/);
    await expect(page.getByRole('heading', { name: 'People and roles', exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await expect(page.getByRole('heading', { name: 'Staff and administrators' })).toBeVisible();
    await search(page, account.email);
}

test('the directory searches read recorded accounts and its facets come from the server', async ({ page }, info) => {
    const account = officer();
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await expect(page.getByText(account.full_name)).toBeVisible();
    await expect(page.getByText(account.email)).toBeVisible();

    await search(page, 'nobody-matches-this-term');
    await expect(page.getByText('No accounts match')).toBeVisible();
    await page.getByRole('link', { name: 'Clear search' }).click();
    await expect(page.getByText(account.full_name)).toBeVisible();

    // The filter panel applies status and role facets on the server and preserves them in pagination.
    const panel = page.getByRole('tabpanel', { name: /^Staff and administrators/ });
    await page.getByRole('button', { name: 'Filters' }).click();
    await panel.getByLabel('Status').selectOption('suspended');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/\/admin\/people\?.*status=suspended/);
    await expect(page.getByText('No accounts match', { exact: false })).toBeVisible();

    await page.getByRole('button', { name: 'Filters' }).click();
    await panel.getByLabel('Status').selectOption('');
    await panel.getByLabel('Role').selectOption({ label: 'Registrar' });
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/\/admin\/people\?.*role=registrar/);
    await expect(page.getByRole('link', { name: 'Export' })).toBeVisible();

    await page.getByRole('tab', { name: 'Roles and permissions' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Permission matrix' })).toBeVisible();
    await expect(page.getByText('derived from the role catalogue')).toBeVisible();
});

test('the grant picker takes its reference from the server instead of a typed code', async ({ page }, info) => {
    const account = officer();
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await page.getByRole('link', { name: `Details for ${account.full_name}` }).click();
    await expect(page).toHaveURL(new RegExp(`[?&]account=${account.id}`));
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByRole('heading', { name: account.full_name })).toBeVisible();
    await expect(drawer.getByRole('heading', { name: 'Assigned permissions' })).toBeVisible();

    await drawer.locator('#assign-role').selectOption({ label: 'Lecturer' });
    const picker = drawer.getByLabel('Course offering');
    await expect(picker).toHaveAttribute('role', 'combobox');
    const endpoint = `/accounts/${account.id}/access/references/offering?q=DEMO-CSC101`;
    const body = await (await page.request.get(endpoint)).json() as { options: { value: string; label: string }[] };
    const target = body.options.find((option) => option.label.includes('DEMO-CSC101'));
    if (target === undefined) {
        throw new Error('The grant reference endpoint did not offer the seeded offering.');
    }
    // Lookup results portal to document.body, so they are outside the drawer subtree.
    await picker.fill('DEMO-CSC101');
    await page.getByRole('option').filter({ hasText: target.label }).first().click();
    await expect(drawer.locator('input[type=hidden][name=reference]')).toHaveValue(target.value);
    await expect(drawer.getByRole('button', { name: 'Grant role' })).toBeVisible();
});
