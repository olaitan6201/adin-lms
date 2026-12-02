import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';
import { count, one } from './write-flow-db';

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

test('each administration URL is the screen that owns the record', async ({ page }, info) => {
    const screens: [string, RegExp][] = [
        ['/admin/reports', /\/admin\/reports$/],
        ['/admin/settings/notifications', /\/admin\/settings\/notifications$/],
        ['/admin/curriculum', /\/admin\/curriculum$/],
    ];
    await signIn(page, info.project.name);
    for (const [url, stays] of screens) {
        await page.goto(url);
        await expect(page).toHaveURL(stays);
        await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    }
});

// B-03 affordances: admin-delivery.js:31 header `New offering`, plus the roster file actions.
test('the delivery register keeps its file actions behind one card Actions menu', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    await page.getByRole('button', { name: 'New offering', exact: true }).first().click();
    const panel = page.getByRole('dialog');
    await expect(panel.getByRole('heading', { name: 'New offering', exact: true })).toBeVisible();
    await expect(panel.getByRole('combobox', { name: /curriculum course/i })).toBeVisible();
    await expect(panel.getByLabel(/registrar offering reference/i)).toBeVisible();
    await panel.getByRole('button', { name: 'Close panel' }).click();
    await expect(panel).toBeHidden();

    // The card carries one Actions button, so the desk keeps two tabs and no format table.
    await expect(page.getByRole('tab', { name: 'Import and export' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Import roster' })).toHaveCount(0);
    const card = page.getByRole('button', { name: 'Actions', exact: true }).first();
    await card.click();
    const menu = page.getByRole('menu');
    await expect(menu.getByRole('menuitem', { name: 'Export register', exact: true }))
        .toHaveAttribute('href', /\/admin\/delivery\/export$/);
    await menu.getByRole('menuitem', { name: 'Import roster' }).click();

    // The import modal only imports: the offering is chosen from the register, never typed.
    await expect(panel.getByRole('heading', { name: 'Import roster', exact: true })).toBeVisible();
    await expect(panel.getByRole('combobox', { name: /^offering/i })).toBeVisible();
    await expect(panel.getByRole('link', { name: 'Export', exact: true })).toHaveCount(0);
    await expect(panel.getByLabel(/roster feed file/i)).toBeVisible();
    await expect(panel.getByRole('button', { name: 'Import', exact: true })).toBeVisible();
    await panel.getByRole('button', { name: 'Close panel' }).click();
    await expect(panel).toBeHidden();
    await expect(card).toBeVisible();
    await expect(page.getByRole('menu')).toHaveCount(0);
});

// The register is paged, so its facets are applied by the server and every answer is the whole match.
test('the offering register filters on the server and carries the narrowing into its download', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    // The roster is a tab of its own, so the register header keeps no separate shortcut to it.
    await expect(page.getByRole('button', { name: 'View roster' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Filters' }).click();
    await page.getByLabel('Search offerings').fill('CSC101');
    await page.getByLabel('Mode').selectOption('blended');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/q=CSC101/);
    await expect(page).toHaveURL(/mode=blended/);

    // The rows are the filtered register, not one page of the whole one.
    await expect(page.getByText('Introduction to Computing').first()).toBeVisible();
    await expect(page.getByText(/Programming Fundamentals/)).toHaveCount(0);

    // The download is offered for the same narrowing the table is showing.
    await page.getByRole('button', { name: 'Actions', exact: true }).first().click();
    await expect(page.getByRole('menuitem', { name: 'Export register', exact: true }))
        .toHaveAttribute('href', '/admin/delivery/export?q=CSC101&mode=blended');
    await page.keyboard.press('Escape');

    await page.getByRole('link', { name: 'Clear' }).click();
    await expect(page).toHaveURL(/\/admin\/delivery$/);
    await expect(page.getByText(/Programming Fundamentals/).first()).toBeVisible();
});

// Publication is a decision, so a row action opens a modal the operator confirms or abandons.
test('the offering row asks before it unpublishes and changes nothing on cancel', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    // A published row is offered the way back only, so the menu cannot suggest a refused transition.
    const row = page.locator('tbody tr').first();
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
});

// Prototype admin-delivery.js:40 `Manage` → Instructor allocation, Reusable structure, Save offering.
test('the offering action allocates instructors and offers the structure copy in one drawer', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    // The register is ordered by registrar reference, so the first row is the published demo offering.
    await page.locator('tbody tr').first().getByRole('button', { name: 'Actions', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Manage', exact: true }).click();
    const drawer = page.getByRole('dialog');

    // Each card is a section the operator opens, and only the team the desk is being asked to save
    // starts open. Collapsing it must not strand the footer action, so the save is clicked closed.
    const allocation = drawer.getByRole('button', { name: /^Instructor allocation/ });
    await expect(allocation).toHaveAttribute('data-state', 'open');
    await expect(drawer.getByRole('button', { name: /^Offering record/ })).toHaveAttribute('data-state', 'closed');
    await expect(drawer.getByRole('combobox', { name: /lead instructor/i })).toHaveValue('Demo Lecturer');

    // The scope is stated rather than chosen: the desk grants the offering, and nothing narrower exists.
    // That statement sits behind the info control, so hovering it has to reveal the facts and Escape dismiss.
    const facts = drawer.getByRole('button', { name: 'What this allocation grants and when it ends' });
    await facts.hover();
    await expect(drawer.getByText('What it grants')).toBeVisible();
    await expect(drawer.getByText(/another offering, the department or the institution/)).toBeVisible();
    await expect(drawer.getByText(/access scope/i)).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(drawer.getByText('What it grants')).toBeHidden();

    const assistants = drawer.getByRole('combobox', { name: /teaching assistants/i });
    await assistants.fill('demo');
    await expect(drawer.getByRole('option', { name: /Demo Lecturer/ })).toBeVisible();
    await expect(drawer.getByRole('checkbox')).toHaveCount(0);

    await expect(drawer.getByRole('button', { name: /^Reusable structure/ })).toHaveAttribute('data-state', 'closed');
    await allocation.click();
    await expect(allocation).toHaveAttribute('data-state', 'closed');
    await drawer.getByRole('button', { name: 'Save offering' }).click();
    await expect(page.getByText('teaching team is saved')).toBeVisible();
    await drawer.getByRole('button', { name: 'Close panel' }).click();
    await expect(drawer).toBeHidden();
});

// The intake drawer must let the panel's own form reach the server, so this writes a draft offering.
test('hand intake registers a draft offering from the drawer', async ({ page }, info) => {
    test.setTimeout(105_000);
    const reference = `E2E-INTAKE-${info.project.name}`;
    // Both viewport projects register through this drawer, so each claims its own free section label.
    const section = info.project.name === 'phone' ? 'D' : 'C';
    await signIn(page, info.project.name);
    await readDesk(page, '/admin/delivery', 'Course delivery');

    await page.getByRole('button', { name: 'New offering', exact: true }).first().click();
    const panel = page.getByRole('dialog');
    await panel.getByLabel(/registrar offering reference/i).fill(reference);

    const course = panel.getByRole('combobox', { name: /curriculum course/i });
    await course.fill('intro to comp');
    await expect(panel.getByRole('option', { name: /DEMO-CSC101/ })).toBeVisible();
    await course.press('ArrowDown');
    await course.press('Enter');

    await panel.getByLabel('Semester', { exact: true }).selectOption({ label: '2026/27: semester 1' });
    await panel.getByLabel('Section', { exact: true }).selectOption({ label: `Section ${section}` });
    await panel.getByLabel('Delivery mode').selectOption({ label: 'Online' });
    await panel.getByRole('button', { name: 'Register offering' }).click();

    await expect(panel).toBeHidden();
    await expect(page.getByText(`${reference} is registered as a draft offering.`)).toBeVisible();

    const offering = one('select id from offerings where external_offering_id = ?', reference);
    expect(offering).not.toBeNull();
    expect(one('select section from offerings where id = ?', offering!)).toBe(section);
    expect(one('select status from offerings where id = ?', offering!)).toBe('draft');
    expect(count('select count(*) from audit_logs where action = ? and subject_key = ?',
        'delivery.offering.created', `offerings:${offering}`)).toBe(1);
});
