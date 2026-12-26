import { examDatabase } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import type { DatabaseSync } from 'node:sqlite';

// The officer sign-in can wait for the next authenticator step, which outlasts the default test budget.
test.describe.configure({ timeout: 90_000 });

/** The officer queue spans every assignment, so the spec pins a script it owns rather than an empty state. */
function queueScript(db: DatabaseSync, assignment: string) {
    const learner = db.prepare(`SELECT e.id AS enrolment, s.user_id AS author, s.matric_number AS matric
        FROM enrolments e JOIN students s ON s.id=e.student_id JOIN offerings o ON o.id=e.offering_id
        WHERE o.external_offering_id='DEMO-CSC101-2026-1' AND e.status='registered' LIMIT 1`)
        .get() as { author: string; enrolment: string; matric: string };
    const submission = randomUUID();
    const version = randomUUID();
    db.prepare('INSERT INTO submissions (id,assignment_id,enrolment_id) VALUES (?,?,?)').run(submission, assignment, learner.enrolment);
    db.prepare(`INSERT INTO submission_versions (id,submission_id,revision,receipt,submitted_at,submitted_by)
        VALUES (?,?,1,?,datetime('now'),?)`).run(version, submission, `E2E-OFFICER-${version}`, learner.author);
    db.prepare('INSERT INTO submission_recipients (id,version_id,enrolment_id) VALUES (?,?,?)').run(randomUUID(), version, learner.enrolment);

    return { matric: learner.matric, submission };
}

// Leaving the script behind would move the institution-wide awaiting count another spec asserts.
function dropScript(db: DatabaseSync, submission: string) {
    const versions = 'SELECT id FROM submission_versions WHERE submission_id=?';

    db.prepare(`DELETE FROM submission_recipients WHERE version_id IN (${versions})`).run(submission);
    db.prepare(`DELETE FROM submission_files WHERE version_id IN (${versions})`).run(submission);
    db.prepare('DELETE FROM submission_versions WHERE submission_id=?').run(submission);
    db.prepare('DELETE FROM submissions WHERE id=?').run(submission);
}

test('the officer edits an assignment and it persists', async ({ page }, info) => {
    const db = examDatabase();
    const item = randomUUID();
    const assignment = randomUUID();
    const title = `Officer draft ${info.project.name}`;
    try {
        // A record this test owns keeps the seeded assignment title available to the other assessment specs.
        db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score,created_at,updated_at)
            SELECT ?,g.id,?,'assignment',0,20,datetime('now'),datetime('now') FROM gradebooks g
            JOIN offerings o ON o.id=g.offering_id WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(item, title);
        db.prepare(`INSERT INTO assignments (id,item_id,instructions,opens_at,due_at,closes_at,accepted_formats,max_bytes,late_policy,editable,group_work)
            VALUES (?,?,?,datetime('now','-1 hour'),datetime('now','+3 day'),datetime('now','+4 day'),'["pdf","docx"]',5242880,'{"allow":false}',0,0)`)
            .run(assignment, item, 'Draft brief owned by the officer desk spec.');
        const script = queueScript(db, assignment);
        await loginOffice(page);
        await page.goto('/admin/assignments');
        await expect(page.getByRole('heading', { name: 'Assignments', exact: true, level: 1 })).toBeVisible();

        const row = page.getByRole('row').filter({ hasText: title });
        await expect(row).toHaveCount(1);
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        const dialog = page.getByRole('dialog');
        const revised = `Reviewed draft ${info.project.name}`;
        await dialog.getByLabel('Title').fill(revised);
        await dialog.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(dialog).toHaveCount(0);

        await page.getByRole('button', { name: /Submission queue/ }).click();
        await expect(page.getByRole('row').filter({ hasText: script.matric })).toBeVisible();

        await page.reload();
        await expect(page.getByText(revised, { exact: true })).toBeVisible();
        dropScript(db, script.submission);
    } finally {
        db.close();
    }
});
