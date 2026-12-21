import { examDatabase, loginWithPassword } from './exam-fixture';
import { loginAs, loginOffice } from './officer-login';
import { authorAssignment, returnDeskMark, submitRevision } from './assignment-roundtrip-helpers';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import type { DatabaseSync } from 'node:sqlite';

function openGradebook(db: DatabaseSync, course: string): string {
    const book = randomUUID();
    const policy = db.prepare('SELECT policy_id AS id FROM gradebooks LIMIT 1').get() as { id: string };
    db.prepare('INSERT INTO gradebooks (id, offering_id, policy_id) VALUES (?,?,?)').run(book, course, policy.id);

    return book;
}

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

for (const scenario of [
    { role: 'lecturer', returnScript: true },
    { role: 'officer', returnScript: true },
    { role: 'lecturer', returnScript: false },
    { role: 'officer', returnScript: false },
]) {
    const { role, returnScript } = scenario;
    const mode = returnScript ? 'script' : 'feedback only';
    test(`the ${role} desk saves then returns ${mode}`, async ({ page, browser }, info) => {
        test.setTimeout(150_000);
        const run = process.env.PORTAL_E2E_RUN!;
        const project = info.project.name;
        const course = readFileSync(join(run, `assignment-${project}.course`), 'utf8').trim();
        const desk = `/lecturer/courses/${course}/assignments`;
        const title = `Study plan ${project} ${role} ${mode}`;
        const db = examDatabase();
        const book = openGradebook(db, course);
        const learner = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });

        try {
            await loginAs(page, `assignment-author-${project}`);
            await page.goto(desk);
            await expect(page.getByRole('heading', { name: 'Assignments and marking', level: 1 })).toBeVisible();
            await expect(page.getByText('No assignments configured yet.')).toBeVisible();
            await authorAssignment(page, title, run, project, returnScript);
            const written = db.prepare('SELECT a.id AS assignment FROM assignments a JOIN assessment_items i ON i.id = a.item_id WHERE i.title = ?')
                .get(title) as { assignment: string };
            const url = `/assignments/${written.assignment}`;
            await loginWithPassword(learner, `exam-learner-${project}`);
            await expect(learner).toHaveURL(/\/student\/overview$/);
            await submitRevision(learner, url, run, project);
            if (role === 'officer') {
                await page.context().clearCookies();
                await loginOffice(page);
            }
            await returnDeskMark(page, learner, role === 'officer' ? '/admin/assignments' : desk, title, returnScript);
            const score = db.prepare('SELECT revision, points, released_at FROM assessment_scores WHERE item_id = (SELECT id FROM assessment_items WHERE title = ?)')
                .get(title) as { revision: number; points: number; released_at: string };
            expect(score.revision).toBe(1);
            expect(Number(score.points)).toBe(8);
            expect(score.released_at).not.toBeNull();
            expect(await learner.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
            await learner.screenshot({ path: join(run, `${project}-${role}-returned.png`), fullPage: true });
        } finally {
            const owned = db.prepare('SELECT id FROM assessment_items WHERE title = ?').get(title) as { id: string } | undefined;
            if (owned) {
                closeRoundtrip(db, book, owned.id);
            }
            await learner.close();
            db.close();
        }
    });
}
