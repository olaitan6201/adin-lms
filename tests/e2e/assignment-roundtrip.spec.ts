import { examDatabase, loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';
import { expect as playwrightExpect, test, type Locator, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import type { DatabaseSync } from 'node:sqlite';

// Two sign-ins and a whole roundtrip, which the phone project runs at 390px wide.
const expect = playwrightExpect.configure({ timeout: 15_000 });

const brief = 'Describe the steps in your study plan and how you will review them.';
const answer = 'Read the brief, schedule study blocks, review progress weekly.';
const comment = 'Clear, achievable steps.';

/**
 * The desk refuses a first assignment on a course whose gradebook nobody has set, and the fixture course is
 * deliberately left unpublished so no other spec sees it. This spec opens the book it needs and closes it.
 */
function openGradebook(db: DatabaseSync, course: string): string {
    const book = randomUUID();
    const policy = db.prepare('SELECT policy_id AS id FROM gradebooks LIMIT 1').get() as { id: string };
    db.prepare('INSERT INTO gradebooks (id, offering_id, policy_id) VALUES (?,?,?)').run(book, course, policy.id);

    return book;
}

/** One desk row, found by the assignment it carries rather than by its position in the table. */
function deskRow(page: Page, title: string): Locator {
    return page.getByRole('row').filter({ hasText: title });
}

/**
 * The brief is written through the shared rich-text field, which is a typing surface rather than a textarea:
 * the caret has to be placed by a click and the words typed into it.
 */
async function writeBrief(page: Page, dialog: Locator): Promise<void> {
    const editor = dialog.getByRole('textbox', { name: 'Instructions', exact: true });
    await editor.click();
    await page.keyboard.type(brief);
    await expect(editor).toContainText(brief);
}

/**
 * A learner may type an answer only while `txt` is an accepted format, so it is chosen from the allow-list the
 * desk carries rather than typed. The picker is keyboard-driven because its results portal outside the panel.
 */
async function acceptTypedAnswer(dialog: Locator): Promise<void> {
    const formats = dialog.getByRole('combobox', { name: 'Accepted formats' });
    await formats.fill('txt');
    await formats.press('Enter');
    await expect(dialog.getByRole('button', { name: 'Remove txt' })).toBeVisible();
}

/**
 * The whole authoring turn on the course desk: the door asks only for a name and a maximum, the item waits on
 * the desk for its settings, and the desk then carries it as an assignment whose window opened today. Every
 * label in this application carries a required mark, so fields are matched by role or by part of a label.
 */
async function authorAssignment(page: Page, title: string, run: string, project: string): Promise<void> {
    await page.locator('header').getByRole('button', { name: 'New assignment' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: 'New assignment' })).toBeVisible();
    await dialog.getByLabel('Title').fill(title);
    await dialog.getByLabel('Maximum mark').fill('10');
    await dialog.getByRole('button', { name: 'Create assignment' }).click();
    await expect(dialog).toHaveCount(0);

    await expect(page.getByRole('heading', { name: 'Awaiting settings' })).toBeVisible();
    await expect(page.getByText('1 item')).toBeVisible();
    await deskRow(page, title).getByRole('button', { name: 'Record settings' }).click();

    await expect(dialog.getByRole('heading', { name: 'Assignment settings' })).toBeVisible();
    await expect(dialog.getByRole('group', { name: 'Submission window' })).toBeVisible();
    await expect(dialog.getByLabel('Opens')).not.toHaveValue('');
    await writeBrief(page, dialog);
    await acceptTypedAnswer(dialog);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: join(run, `${project}-assignment-settings.png`) });
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toHaveCount(0);

    await expect(page.getByRole('heading', { name: 'Awaiting settings' })).toHaveCount(0);
    await expect(deskRow(page, title).getByText('Open', { exact: true })).toBeVisible();
    await expect(page.getByText('1 assignment')).toBeVisible();
}

/** The learner's own turn: an empty submit is named back, and a written one is received and closed. */
async function submitRevision(learner: Page, url: string, run: string, project: string): Promise<void> {
    await learner.goto(url);
    await expect(learner.getByRole('region', { name: 'Assignment brief' }).getByText(brief)).toBeVisible();
    await expect(learner.getByText('One submission only.')).toBeVisible();
    await expect(learner.getByText('No submissions yet.')).toBeVisible();

    await learner.getByRole('button', { name: 'Submit revision' }).click();
    await expect(learner.getByRole('group', { name: 'Check your entries' })).toBeFocused();
    const field = learner.getByRole('textbox', { name: 'Answer', exact: true });
    await expect(field).toHaveAccessibleDescription(/required/i);
    await learner.keyboard.press('Tab');
    await expect(field).toBeFocused();
    expect(await learner.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await learner.screenshot({ path: join(run, `${project}-submission-error.png`) });

    await field.fill(answer);
    await learner.getByRole('button', { name: 'Submit revision' }).click();
    const received = learner.getByRole('region', { name: 'Submission received' });
    await expect(received.getByText('Revision received.')).toBeVisible();
    await expect(received.getByText('This assignment accepts one submission.')).toBeVisible();
    await expect(learner.getByRole('button', { name: 'Submit revision' })).toHaveCount(0);
}

/**
 * The desk marks inside its own drawer, which offers no release: an incomplete mark is refused there, the panel
 * stays open on the error and the queue still awaits, because the mark that reaches the learner is final.
 */
async function refuseDeskMark(page: Page, desk: string, title: string): Promise<void> {
    await page.goto(desk);
    await page.getByRole('navigation', { name: 'Page sections' }).getByRole('button', { name: /Marking queue/ }).click();
    await expect(page.getByText('1 awaiting')).toBeVisible();

    const row = deskRow(page, title);
    await expect(row.getByText('Awaiting marking')).toBeVisible();
    await row.getByRole('button', { name: 'Open', exact: true }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: 'Submitted work' })).toBeVisible();
    await expect(dialog.getByText(answer)).toBeVisible();
    await dialog.getByLabel('Points awarded').fill('8');
    await dialog.getByLabel('Points awarded').fill('');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog.getByRole('group', { name: 'Check your entries' })).toBeVisible();
    await expect(dialog.getByText('Enter the total points for this item.')).toBeVisible();
    await dialog.getByRole('button', { name: 'Close panel' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(deskRow(page, title).getByText('Awaiting marking')).toBeVisible();
}

/** The lecturer returns the mark from the assignment page, past the maximum first so the ceiling is proven. */
async function returnMark(page: Page, url: string): Promise<void> {
    await page.goto(url);
    await expect(page.getByText('Marking workspace')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Revision 1 · On time' })).toBeVisible();

    const disclosure = page.getByRole('button', { name: 'Mark this revision', exact: true });
    await disclosure.click();
    await expect(disclosure).toHaveAttribute('aria-expanded', 'true');

    const points = page.getByRole('spinbutton', { name: 'Points', exact: true });
    const feedback = page.getByRole('textbox', { name: 'Feedback', exact: true });
    await points.fill('11');
    await feedback.fill(comment);
    await page.getByLabel('Reason for this mark').fill('Accurate planning sequence');
    await page.getByLabel('Return this mark and feedback to the recipients').check();
    await page.getByRole('button', { name: 'Record mark' }).click();
    await expect(points).toHaveAccessibleDescription(/exceed/i);
    await expect(feedback).toHaveValue(comment);

    await points.fill('8');
    await page.getByRole('button', { name: 'Record mark' }).click();
    await expect(page.getByText(/Mark: 8.*Returned/)).toBeVisible();
}

/** Every record the roundtrip wrote hangs off the item, so the course is taken back through it in order. */
function closeRoundtrip(db: DatabaseSync, book: string, item: string): void {
    const scores = 'SELECT id FROM assessment_scores WHERE item_id = ?';
    const versions = 'SELECT v.id FROM submission_versions v JOIN submissions s ON s.id = v.submission_id JOIN assignments a ON a.id = s.assignment_id WHERE a.item_id = ?';
    const submissions = 'SELECT s.id FROM submissions s JOIN assignments a ON a.id = s.assignment_id WHERE a.item_id = ?';
    const assignments = 'SELECT id FROM assignments WHERE item_id = ?';
    const reports = 'SELECT r.id FROM originality_reports r JOIN submission_versions v ON v.id = r.submission_version_id JOIN submissions s ON s.id = v.submission_id JOIN assignments a ON a.id = s.assignment_id WHERE a.item_id = ?';

    db.prepare(`DELETE FROM assessment_criterion_feedback WHERE score_id IN (${scores})`).run(item);
    db.prepare(`DELETE FROM grade_inputs WHERE score_id IN (${scores})`).run(item);
    db.prepare('DELETE FROM assessment_scores WHERE item_id = ?').run(item);
    db.prepare(`DELETE FROM submission_recipients WHERE version_id IN (${versions})`).run(item);
    db.prepare(`DELETE FROM submission_files WHERE version_id IN (${versions})`).run(item);
    db.prepare(`DELETE FROM submission_reviews WHERE submission_version_id IN (${versions})`).run(item);
    db.prepare(`DELETE FROM originality_matches WHERE report_id IN (${reports}) OR against_submission_version_id IN (${versions})`).run(item, item);
    db.prepare(`DELETE FROM originality_reports WHERE submission_version_id IN (${versions})`).run(item);
    db.prepare(`DELETE FROM submission_versions WHERE submission_id IN (${submissions})`).run(item);
    db.prepare(`DELETE FROM submissions WHERE assignment_id IN (${assignments})`).run(item);
    db.prepare(`DELETE FROM assignment_references WHERE assignment_id IN (${assignments})`).run(item);
    db.prepare('DELETE FROM assignments WHERE item_id = ?').run(item);
    db.prepare('DELETE FROM assessment_items WHERE id = ?').run(item);
    db.prepare('DELETE FROM gradebooks WHERE id = ?').run(book);
}

test('the lecturer opens an assignment, marks the revision and returns it', async ({ page, browser }, info) => {
    test.setTimeout(150_000);
    const run = process.env.PORTAL_E2E_RUN!;
    const project = info.project.name;
    const course = readFileSync(join(run, `assignment-${project}.course`), 'utf8').trim();
    const desk = `/lecturer/courses/${course}/assignments`;
    const title = `Study plan ${project}`;
    const db = examDatabase();
    const book = openGradebook(db, course);
    const learner = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });

    try {
        await loginAs(page, `assignment-author-${project}`);
        await page.goto(desk);
        await expect(page.getByRole('heading', { name: 'Assignments and marking', level: 1 })).toBeVisible();
        await expect(page.getByText('No assignments configured yet.')).toBeVisible();
        await authorAssignment(page, title, run, project);

        const written = db.prepare('SELECT a.id AS assignment FROM assignments a JOIN assessment_items i ON i.id = a.item_id WHERE i.title = ?')
            .get(title) as { assignment: string };
        const url = `/assignments/${written.assignment}`;

        await loginWithPassword(learner, `exam-learner-${project}`);
        await expect(learner).toHaveURL(/\/student\/overview$/);
        await submitRevision(learner, url, run, project);

        await refuseDeskMark(page, desk, title);
        await returnMark(page, url);

        await learner.reload();
        await expect(learner.getByRole('heading', { name: 'Feedback' })).toBeVisible();
        await expect(learner.getByText(comment)).toBeVisible();
        await expect(learner.getByText(/Mark: 8/)).toHaveCount(0);
        expect(await learner.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await learner.screenshot({ path: join(run, `${project}-returned.png`), fullPage: true });
    } finally {
        const owned = db.prepare('SELECT id FROM assessment_items WHERE title = ?').get(title) as { id: string } | undefined;
        if (owned) {
            closeRoundtrip(db, book, owned.id);
        }
        await learner.close();
        db.close();
    }
});
