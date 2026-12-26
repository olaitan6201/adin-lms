import { expect, test, type Page } from '@playwright/test';
import { loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';
import { dbAll, demoCourse, demoOfferingId, one } from './write-flow-db';

test.describe.configure({ timeout: 240_000 });

/**
 * The week the demo campus is seeded with, read back from the run's own database.
 *
 * Every expectation below is a record the seeder wrote, so the journey fails when a desk stops showing what
 * the week actually holds rather than when a hand-written string goes stale.
 */
function seededWeek() {
    const offering = demoOfferingId();

    return {
        offering,
        course: demoCourse(),
        sessions: dbAll(
            'select title from classes where offering_id = ? order by starts_at',
            offering,
        ).map((row) => String(row.title)),
        assignment: one(
            `select ai.title from assessment_items ai
             join gradebooks g on g.id = ai.gradebook_id
             where g.offering_id = ? order by ai.created_at limit 1`,
            offering,
        ),
        seminarId: one('select id from forums where offering_id = ? limit 1', offering),
        seminar: one('select title from forums where offering_id = ? limit 1', offering),
        components: dbAll(
            `select c.title from assessment_components c
             join gradebooks g on g.id = c.gradebook_id
             where g.offering_id = ? order by c.position`,
            offering,
        ).map((row) => String(row.title)),
    };
}


/** Opens a desk and refuses to praise a page the server would not have shown its owner. */
async function arrive(page: Page, path: string, desk: string) {
    await page.goto(path);
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 1 }), `${desk} refused the signed-in role`).not.toHaveText('This action is restricted');
}

/** The desks keep a compact copy of a title for narrow widths, so only what a person can see is counted. */
async function shows(page: Page, text: string, desk: string) {
    const seen = page.getByText(text, { exact: true }).locator('visible=true').first();
    await expect(seen, `${desk} has no visible record of ${text}`).toBeVisible();
}

test('the lecturer carries the week from the classroom desk to the marking queue', async ({ page }) => {
    const week = seededWeek();
    expect(week.sessions.length, 'the seeded week must carry at least one class').toBeGreaterThan(0);
    expect(week.assignment, 'the seeded week must carry an assignment').toBeTruthy();
    await loginAs(page, 'lecturer');
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);

    await arrive(page, `/lecturer/classroom/${week.offering}`, 'the classroom desk');
    for (const title of week.sessions) {
        await shows(page, title, 'the classroom desk');
    }

    await arrive(page, `/lecturer/courses/${week.offering}/assignments`, 'the marking queue');
    await shows(page, week.assignment!, 'the marking queue');

    await arrive(page, `/community/forums/${week.seminarId}`, 'the seminar');
    await shows(page, week.seminar!, 'the seminar');
});

test('the learner meets the same week from their own side', async ({ page }) => {
    const week = seededWeek();
    await loginWithPassword(page, 'ada');
    await expect(page).toHaveURL(/\/student\/overview$/);

    await arrive(page, '/student/assignments', 'the assignment list');
    await shows(page, week.assignment!, 'the assignment list');

    await arrive(page, '/student/courses', 'the course list');
    await shows(page, week.course.title, 'the course list');

    await arrive(page, `/courses/${week.offering}/learning/classes`, 'the class list');
    for (const title of week.sessions) {
        await shows(page, title, 'the class list');
    }
});

test('the office grades the same week on the gradebook desk', async ({ page }, info) => {
    const week = seededWeek();
    expect(week.components.length, 'the seeded gradebook must carry its components').toBeGreaterThan(0);
    await loginAs(page, `structure-${info.project.name}`);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);

    await arrive(page, `/admin/gradebook?offering=${week.offering}`, 'the gradebook desk');
    await expect(page.locator('input[name=offering]'), 'the desk is scoped to another offering').toHaveValue(week.offering);

    // The sheet abbreviates a column title that will not fit, so the count is checked against the seed and
    // only the titles short enough to survive whole are matched by name.
    await expect(page.getByRole('columnheader').filter({ hasText: /\/\d+$/ }), 'the score sheet lost a component column')
        .toHaveCount(week.components.length);
    for (const component of week.components.filter((title) => title.length <= 9)) {
        const header = page.getByRole('columnheader', { name: new RegExp(`^${component} /\\d+$`) });
        await expect(header.first(), `the score sheet has no column for ${component}`).toBeVisible();
    }
});
