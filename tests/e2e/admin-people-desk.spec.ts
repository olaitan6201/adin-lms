import { examDatabase } from './exam-fixture';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

// Only the super administrator role holds GrantsManage, which is what makes the details
// drawer show the live identity card with its role and idle logout controls.
test.describe.configure({ timeout: 90_000 });

const admin = (project: string) => `privacy-${project}`;

type Account = { full_name: string; email: string; id: string; status: string };

/** Reads the account the directory is asked to find, so no assertion types an institutional reference from memory. */
function officer(project: string): Account {
    return accountByEmail(project, 'exam-office');
}

/**
 * The account the drawer writes against.
 *
 * Saving a role change replaces the account's grant, so the officer the other desks sign in as cannot be the
 * subject here: a re-rolled officer answers the assignment desk with an access error for the rest of the shard.
 */
function subject(project: string): Account {
    return accountByEmail(project, 'directory-subject');
}

function accountByEmail(project: string, prefix: string): Account {
    const db = examDatabase();
    const account = db.prepare(`SELECT id, full_name, email, status FROM users
        WHERE email=?`).get(`${prefix}-${project}@demo.example.test`) as Account;
    db.close();

    return account;
}

async function signIn(page: Page, project: string) {
    await loginAs(page, admin(project));
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

/**
 * Types a term, submits it and waits for the server's answer.
 *
 * The desk keeps the previous rows on screen until the visit lands, and that commit re-renders the search box, so a
 * fill typed before it settles lands on the node the visit is about to replace and is dropped with it.
 */
async function search(page: Page, term: string, shown: number) {
    const panel = page.getByRole('tabpanel', { name: /^Staff and administrators/ });
    const field = panel.getByLabel('Search staff');
    await field.fill(term);
    await field.press('Enter');
    await expect(panel.getByText(`${shown} shown`, { exact: true })).toBeVisible();
}

/**
 * Opens the facet panel. An applied visit leaves it open, and the toggle closes it, so the walk cannot click blindly.
 * The name is exact because the open panel carries its own "Apply filters" button.
 */
async function openFilters(page: Page) {
    const toggle = page.getByRole('button', { name: 'Filters', exact: true });
    if ((await toggle.getAttribute('aria-expanded')) === 'true') {
        return;
    }

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
}

async function openDirectory(page: Page, account: Account) {
    await page.goto('/admin/people');
    await expect(page).toHaveURL(/\/admin\/people$/);
    await expect(page.getByRole('heading', { name: 'People and roles', exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await expect(page.getByRole('heading', { name: 'Staff and administrators' })).toBeVisible();
    await search(page, account.email, 1);
}

test('the directory searches read recorded accounts and its facets come from the server', async ({ page }, info) => {
    const account = officer(info.project.name);
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await expect(page.getByText(account.full_name)).toBeVisible();
    await expect(page.getByText(account.email)).toBeVisible();

    await search(page, 'nobody-matches-this-term', 0);
    await expect(page.getByText('No accounts match')).toBeVisible();
    await page.getByRole('link', { name: 'Clear search' }).click();
    await expect(page.getByText(account.full_name)).toBeVisible();

    // The filter panel applies status and role facets on the server and preserves them in pagination.
    const panel = page.getByRole('tabpanel', { name: /^Staff and administrators/ });
    await openFilters(page);
    await panel.getByLabel('Status').selectOption('suspended');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/\/admin\/people\?.*status=suspended/);
    await expect(page.getByText('No accounts match', { exact: false })).toBeVisible();

    await openFilters(page);
    await panel.getByLabel('Status').selectOption('');
    await panel.getByLabel('Role').selectOption({ label: 'Registrar' });
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/\/admin\/people\?.*role=registrar/);
    await expect(page.getByRole('link', { name: 'Export' })).toBeVisible();

    await page.getByRole('tab', { name: 'Roles and permissions' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Role register' })).toBeVisible();
    // The register is a table on desktop and cards on phones, so match the visible label either way.
    await expect(page.getByText('Modules').locator('visible=true').first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Permission matrix' })).toBeVisible();
    await expect(page.getByText('Read as: full access, named scope, or no access')).toBeVisible();
});

test('the drawer saves role, idle and reference changes through its live controls', async ({ page }, info) => {
    const account = subject(info.project.name);
    await signIn(page, info.project.name);
    await openDirectory(page, account);
    await page.getByRole('link', { name: `Details for ${account.full_name}` }).click();
    await expect(page).toHaveURL(new RegExp(`[?&]account=${account.id}`));
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByRole('heading', { name: account.full_name })).toBeVisible();
    await expect(drawer.getByText('Identity')).toBeVisible();
    await expect(drawer.getByRole('heading', { name: 'Active sessions' })).toBeVisible();
    await expect(drawer.getByText('Revoke any session that should no longer be valid')).toBeVisible();

    // The status action is a direct button beside the badges — no Change status toggle.
    const statusAction = account.status === 'active' ? 'Suspend' : 'Reactivate';
    await expect(drawer.getByRole('button', { name: `${statusAction} ${account.full_name}` })).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Change status' })).toHaveCount(0);

    // Role and idle logout are enabled controls on the identity card, saved by the footer.
    const roleSelect = drawer.locator('select[name=role]');
    const idleSelect = drawer.locator('select[name=idle_minutes]');
    await expect(roleSelect).toBeEnabled();
    await expect(idleSelect).toBeEnabled();
    await expect(drawer.getByRole('button', { name: 'Save changes' })).toBeVisible();

    // Assigned permissions opens a read-only detail modal; no actions are offered inside.
    await drawer.getByRole('button', { name: 'Assigned permissions' }).click();
    const modal = page.getByRole('dialog', { name: 'Assigned permissions' });
    await expect(modal.getByText('Everything this account can see and change through its roles')).toBeVisible();
    await expect(modal.getByRole('button')).toHaveCount(2);
    await modal.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(modal).toHaveCount(0);

    // Assigning a scoped role asks for its reference on the spot, backed by the server lookup.
    await roleSelect.selectOption({ label: 'Lecturer' });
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

    await idleSelect.selectOption('15');
    await drawer.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText(`Saved changes for ${account.full_name}.`)).toBeVisible();
    await expect(drawer.locator('select[name=role]')).toHaveValue('lecturer');
    await expect(drawer.locator('select[name=idle_minutes]')).toHaveValue('15');
});

test('the students tab reports roster figures and opens the record drawer', async ({ page }, info) => {
    const db = examDatabase();
    // Roster rows that never received a profile import have no source_name; the desk falls
    // back to the matric number, so the lookup must use the same coalesced label.
    const student = db.prepare(`SELECT id, COALESCE(source_name, matric_number) AS source_name, matric_number FROM students
        ORDER BY external_student_id LIMIT 1`).get() as { id: string; source_name: string; matric_number: string };
    db.close();

    await signIn(page, info.project.name);
    await page.goto('/admin/people');
    await page.getByRole('tab', { name: 'Students' }).press('Enter');
    const panel = page.getByRole('tabpanel', { name: /^Students/ });
    await expect(panel.getByText('Last import')).toBeVisible();
    await expect(panel.getByText('Pending activation')).toBeVisible();
    await expect(panel.getByText('Attendance alerts')).toBeVisible();
    await expect(panel.getByRole('columnheader', { name: 'Attendance' })).toBeVisible();
    await expect(panel.getByRole('columnheader', { name: 'GPA' })).toBeVisible();

    await panel.getByRole('link', { name: `Open record for ${student.source_name}` }).click();
    await expect(page).toHaveURL(new RegExp(`[?&]student=${student.id}`));
    const drawer = page.getByRole('dialog');
    await expect(drawer.getByRole('heading', { name: student.source_name })).toBeVisible();
    // Without a profile import the matric is both the heading and the subtitle, so the
    // text match is not unique — the matric just needs to be present in the drawer.
    expect(await drawer.getByText(student.matric_number).count()).toBeGreaterThan(0);
    await expect(drawer.getByText('Learning history')).toBeVisible();

    await drawer.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(page).not.toHaveURL(new RegExp(`[?&]student=`));
});
