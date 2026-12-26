import { count, dbAll, demoCourse, demoOfferingId, one } from './write-flow-db';
import { expect, test, type Page } from '@playwright/test';
import { loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';

test.describe.configure({ timeout: 240_000 });

/**
 * The one teaching week the demo campus seeds for `DEMO-CSC101-2026-1`.
 *
 * The records are named rather than picked by sort order: a whole-suite run reaches an offering that also
 * carries other specs' rows, and those can arrive with no `created_at`, so "the first item in the book" is
 * another test's leftover. Each name is checked against the database first, so a seeder that stops writing
 * the week fails here with the record it dropped rather than three browser steps later.
 */
const WEEK = {
    assignment: 'Computing reflection',
    seminar: 'Computing seminar',
    classTitle: 'Algorithms in everyday life',
};

/** The heading a score sheet can print for an item, with the ceiling padded the way the server stores it. */
function heading(title: string, maximum: number | string) {
    const printed = title.length > 9 ? `${title.slice(0, 9)}...` : title;

    return `${printed} /${ceiling(maximum)}`.toUpperCase();
}

function ceiling(value: number | string) {
    const points = String(value);
    if (!points.includes('.')) {
        return points;
    }

    return points.replace(/0+$/, '').replace(/\.$/, '') || '0';
}

function seededWeek() {
    const offering = demoOfferingId();
    const course = demoCourse();

    const [assignment] = dbAll(
        `select ai.title, ai.maximum_score from assessment_items ai
         join assignments a on a.item_id = ai.id
         join gradebooks g on g.id = ai.gradebook_id
         where g.offering_id = ? and ai.title = ?`,
        offering,
        WEEK.assignment,
    ) as { title: string; maximum_score: number | string }[];
    expect(assignment, 'the demo week must seed an open assignment').toBeDefined();

    expect(
        count('select count(*) from classes where offering_id = ? and title = ?', offering, WEEK.classTitle),
        'the demo week must seed a scheduled class',
    ).toBe(1);

    const seminarId = one('select id from forums where offering_id = ? and title = ?', offering, WEEK.seminar);
    expect(seminarId, 'the demo week must seed its seminar').toBeTruthy();

    return { offering, course, seminarId: seminarId!, assignment };
}

/** Opens a desk and refuses to praise a page the server would not have shown its owner. */
async function arrive(page: Page, path: string, desk: string) {
    await page.goto(path);
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 1 }), `${desk} refused the signed-in role`).not.toHaveText('This action is restricted');
}

/**
 * A desk keeps a compact copy of a title for a width the whole title will not fit in, and a plain text match
 * resolves to that hidden twin. Only what a person can see counts as the desk holding the record.
 */
async function shows(page: Page, text: string, desk: string) {
    const seen = page.getByText(text, { exact: true }).locator('visible=true').first();
    await expect(seen, `${desk} has no visible record of ${text}`).toBeVisible();
}

test('the lecturer carries the week from the classroom desk to the marking queue', async ({ page }) => {
    const week = seededWeek();
    await loginAs(page, 'lecturer');
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);

    await arrive(page, `/lecturer/classroom/${week.offering}`, 'the classroom desk');
    await shows(page, WEEK.classTitle, 'the classroom desk');

    await arrive(page, `/lecturer/courses/${week.offering}/assignments`, 'the marking queue');
    await shows(page, WEEK.assignment, 'the marking queue');

    await arrive(page, `/community/forums/${week.seminarId}`, 'the seminar');
    await shows(page, WEEK.seminar, 'the seminar');
});

test('the learner meets the same week from their own side', async ({ page }) => {
    const week = seededWeek();
    await loginWithPassword(page, 'ada');
    await expect(page).toHaveURL(/\/student\/overview$/);

    await arrive(page, '/student/assignments', 'the assignment list');
    await shows(page, WEEK.assignment, 'the assignment list');

    await arrive(page, '/student/courses', 'the course list');
    await shows(page, week.course.title, 'the course list');

    await arrive(page, `/courses/${week.offering}/learning/classes`, 'the class list');
    await shows(page, WEEK.classTitle, 'the class list');
});

test('the office grades the same week on the gradebook desk', async ({ page }, info) => {
    const week = seededWeek();
    await loginAs(page, `structure-${info.project.name}`);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);

    await arrive(page, `/admin/gradebook?offering=${week.offering}`, 'the gradebook desk');
    await expect(page.locator('input[name=offering]'), 'the desk is scoped to another offering').toHaveValue(week.offering);

    // The sheet marks against assessment items, so the week's assignment is a column under whatever part of
    // its title fits the header, with the ceiling the item carries.
    const headers = (await page.getByRole('columnheader').allInnerTexts())
        .map((header) => header.replace(/\s+/g, ' ').trim().toUpperCase());
    const column = heading(week.assignment.title, week.assignment.maximum_score);
    expect(headers, `the score sheet has no column for ${week.assignment.title} beside ${headers.join(' | ')}`)
        .toContain(column);
});
