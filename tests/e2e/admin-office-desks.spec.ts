import { expect, test, type Locator, type Page } from '@playwright/test';
import { loginAs } from './officer-login';

// The seeded institutional administrator holds every office-desk gate, so one identity drives both viewport projects.
const admin = (project: string) => `structure-${project}`;
const DEMO_OFFERING = 'DEMO-CSC101-2026-1';

const desks: [string, string][] = [
    ['/admin/delivery', 'Course delivery'],
    ['/admin/calendar', 'Calendar'],
    ['/admin/classroom', 'Live classroom'],
    ['/admin/communication', 'Communication'],
];

type Option = { value: string; label: string };

async function lookup(page: Page, path: string, query: string) {
    const response = await page.request.get(`${path}?q=${query}`);
    const body = await response.json() as { options: Option[] };

    return body.options;
}

/**
 * Reads the label from the same server-backed endpoint the picker queries, then chooses it, so the desk
 * is exercised the way a person uses it: search, then pick a reference, never type an institutional id.
 */
async function pick(page: Page, field: Locator, path: string, query: string, value: (option: Option) => boolean) {
    const options = await lookup(page, path, query);
    const target = options.find(value);
    if (target === undefined) {
        throw new Error(`The ${path} lookup did not offer ${query}.`);
    }
    await expect(field).toHaveAttribute('role', 'combobox');
    await field.fill(query);
    await page.getByRole('option').filter({ hasText: target.label }).first().click();

    return target;
}

async function signIn(page: Page, login: string) {
    await loginAs(page, login);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

async function readDesk(page: Page, path: string, heading: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1, name: heading })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    await expect(page.locator('#portal-content')).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('every office desk reads its records under one page title on the desk width', async ({ page }, info) => {
    test.setTimeout(150_000);
    await signIn(page, admin(info.project.name));
    await page.goto('/admin/overview');
    await expect(page).toHaveURL(/admin\/overview$/);
    for (const [path, heading] of desks) {
        await readDesk(page, path, heading);
    }
});

test('the content desk loads a real lesson register only after an offering is chosen by search', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    await page.goto('/admin/content');
    await expect(page.getByRole('heading', { level: 1, name: 'Content library' })).toBeVisible();
    await expect(page.getByText('Choose an offering above to read its real lesson register')).toBeVisible();
    await pick(page, page.getByLabel('Offering'), '/admin/content/offerings', DEMO_OFFERING,
        (option) => option.value === DEMO_OFFERING);
    await page.getByRole('button', { name: 'Load library' }).press('Enter');
    await expect(page.getByRole('button', { name: 'Add lesson' }).first()).toBeVisible();
    await expect(page.getByRole('tab', { name: /Lessons/ })).toBeVisible();
    await page.getByRole('tab', { name: /Authoring checklist/ }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Authoring completeness' })).toBeVisible();
});

test('the course desk resolves a catalogue course from the code the administrator typed', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    await page.goto('/admin/course');
    await expect(page.getByRole('heading', { level: 1, name: 'Course record' })).toBeVisible();
    await pick(page, page.getByLabel('Find a course'), '/admin/course/courses', 'DEMO-CSC101',
        (option) => option.label.startsWith('DEMO-CSC101'));
    await expect(page.getByRole('heading', { level: 1, name: /DEMO-CSC101/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Clear' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
});

test('the communication desk writes a notice heading that stays optional', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    await page.goto('/admin/communication');
    await page.getByRole('tab', { name: 'Announcements' }).press('Enter');
    const composer = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Publish an institution announcement' }) });
    const title = composer.getByLabel('Title', { exact: true });
    await expect(title).toBeVisible();
    await expect(title).toHaveAttribute('maxlength', '191');
    await expect(title).not.toHaveAttribute('required', '');
    await expect(composer.getByLabel(/Message/)).toHaveAttribute('required', '');
});

test('the classroom desk schedules a class against a searched offering instead of a typed reference', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    await page.goto('/admin/classroom');
    await page.getByRole('button', { name: 'Schedule class' }).first().press('Enter');
    const panel = page.getByRole('dialog');
    await expect(panel.getByRole('heading', { name: 'Schedule class' })).toBeVisible();
    await pick(page, panel.getByLabel('Course'), '/admin/classroom/offerings', DEMO_OFFERING,
        (option) => option.value === DEMO_OFFERING);
    await expect(panel.getByRole('button', { name: 'Save' })).toBeVisible();
    await panel.getByRole('button', { name: 'Close', exact: true }).press('Enter');
    await expect(panel.getByRole('combobox')).toHaveCount(0);
    await expect(page.getByRole('heading', { level: 1, name: 'Live classroom' })).toBeVisible();
});
