import { expect, test, type Page } from '@playwright/test';
import { loginAs } from './officer-login';
import { DEMO_COURSE_CODE, demoCourse, demoOfferingId } from './write-flow-db';

// The seeded institutional administrator holds every office-desk gate, so one identity drives both viewport projects.
const admin = (project: string) => `structure-${project}`;
const DEMO_OFFERING = 'DEMO-CSC101-2026-1';

/** The content, classroom and course desks each own one record, so their sweep carries the demo offering. */
const desks = (offering: string): [string, string][] => [
    ['/admin/delivery', 'Course delivery'],
    ['/admin/calendar', 'Calendar'],
    [`/admin/classroom/${offering}`, 'Live classroom'],
    ['/admin/communication', 'Communication'],
];

type Option = { value: string; label: string; record?: string };

async function lookup(page: Page, path: string, query: string) {
    const response = await page.request.get(`${path}?q=${query}`);
    const body = await response.json() as { options: Option[] };

    return body.options;
}

/**
 * Reads the record through the same server-backed lookup the rail picker queries, so the desk is reached
 * the way a person reaches it: search, then pick a reference, never type an institutional id.
 */
async function resolve(page: Page, path: string, query: string, value: (option: Option) => boolean) {
    const target = (await lookup(page, path, query)).find(value);
    if (target === undefined) {
        throw new Error(`The ${path} lookup did not offer ${query}.`);
    }

    return target;
}

async function signIn(page: Page, login: string) {
    await loginAs(page, login);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

/** The offering lookup keys a row by its registrar reference and carries the uuid the desk address wants. */
async function offeringRecord(page: Page): Promise<string> {
    const chosen = await resolve(page, '/admin/offerings', DEMO_OFFERING, (option) => option.value === DEMO_OFFERING);
    expect(chosen.label).toContain(DEMO_COURSE_CODE);

    return String(chosen.record);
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
    for (const [path, heading] of desks(demoOfferingId())) {
        await readDesk(page, path, heading);
    }
});

test('the content desk loads a real lesson register for the offering chosen by search', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    await page.goto(`/admin/content/${await offeringRecord(page)}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Content library' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Weekly modules' })).toBeVisible();
    await expect(page.getByText('Getting started: Introduction to Computing').first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Add module' })).toBeVisible();
    await expect(page.getByRole('tab', { name: 'Modules' })).toBeVisible();
    await page.getByRole('tab', { name: /Authoring checklist/ }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Authoring completeness' })).toBeVisible();
});

test('the course desk resolves a catalogue course searched by its code', async ({ page }, info) => {
    test.setTimeout(120_000);
    const course = demoCourse();
    await signIn(page, admin(info.project.name));

    const chosen = await resolve(page, '/admin/course/options', course.code, (option) => option.value === course.id);
    await page.goto(`/admin/course/${chosen.value}`);
    await expect(page.getByRole('heading', { level: 1, name: `${course.code} · ${course.title}` })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Course overview' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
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

test('the classroom desk fixes the class to the searched offering instead of a typed reference', async ({ page }, info) => {
    test.setTimeout(120_000);
    await signIn(page, admin(info.project.name));
    const offering = await offeringRecord(page);
    await page.goto(`/admin/classroom/${offering}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Live classroom' })).toBeVisible();
    await page.getByRole('button', { name: 'Schedule class' }).first().press('Enter');
    const panel = page.getByRole('dialog');
    await expect(panel.getByRole('heading', { name: 'Schedule class' })).toBeVisible();

    // The offering is carried by the address the desk was opened at, so the form reads it back instead of asking.
    await expect(panel.getByLabel('Course', { exact: true })).toHaveValue(/Introduction to Computing/);
    await expect(panel.locator('input[name=offering]')).toHaveValue(DEMO_OFFERING);
    await expect(panel.getByRole('button', { name: 'Save' })).toBeVisible();
    await panel.getByRole('button', { name: 'Close panel' }).press('Enter');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('heading', { level: 1, name: 'Live classroom' })).toBeVisible();
});
