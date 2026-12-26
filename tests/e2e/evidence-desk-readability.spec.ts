import { expect, test, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { verifyReadableDesks } from './desk-readability';
import { openHall, sitting, sitThePaper } from './exam-fixture';
import { loginAs, signInTo } from './officer-login';
import { DEMO_OFFERING, demoOfferingId, one } from './write-flow-db';
import type { DatabaseSync } from 'node:sqlite';

/**
 * The assessment record desks, measured at the width the ledgers flagged.
 *
 * Every other readability walk opens a desk a list page reaches. These are reached by a record id, so the fixture
 * reads its own ids out of the run's database and the walk is of a desk a person can actually be sent to.
 */
test.describe.configure({ timeout: 300_000 });

/** Rows this walk owns, so cleanup names them instead of guessing at the newest match. */
type Owned = { grade: string; brief: string; items: string[]; scores: string[] };

/** Opens a desk and refuses to measure a page the server would not have shown its owner. */
async function openDesk(page: Page, path: string) {
    await page.goto(path);
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 1 }), `${path} refused the signed-in role`).not.toHaveText('This action is restricted');
}

/** The demo offering's own book, since a gradebook is unique per offering. */
function demoBook(): string {
    return one('select id from gradebooks where offering_id = ?', demoOfferingId())!;
}

/**
 * An unweighted record, because the book's weights have to stay at 100% for every other desk that reads it.
 *
 * The frozen evidence desk prints the weight the calculation applied rather than the live item's, so the row it is
 * measured over carries its own.
 */
function addItem(db: DatabaseSync, book: string, title: string, kind: string) {
    const item = randomUUID();
    db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score,created_at,updated_at)
        VALUES (?,?,?,?,'0','20',datetime('now'),datetime('now'))`).run(item, book, title, kind);

    return item;
}

/** The learner's own seat in the demo offering, which is what a frozen result belongs to. */
function learnerSeat(db: DatabaseSync, login: string): string {
    return one(`select e.id from enrolments e join offerings o on o.id = e.offering_id
        join students s on s.id = e.student_id join users u on u.id = s.user_id
        where o.external_offering_id = ? and u.email = ? and e.status = 'registered'`, DEMO_OFFERING, `${login}@demo.example.test`)!;
}

/**
 * A revision-one result an officer has not decided yet, with the mark that produced it frozen against it.
 *
 * The desk reads its bands from the policy the book was graded under, so the grade points at that policy rather
 * than a copy — a result with no scale behind it renders an empty boundary list, which is not the desk on show.
 */
function freezeResult(db: DatabaseSync, owned: Owned, book: string, enrolment: string): string {
    const item = addItem(db, book, 'Readable evidence result', 'manual');
    owned.items.push(item);
    const score = randomUUID();
    db.prepare(`INSERT INTO assessment_scores (id,item_id,enrolment_id,revision,points,changed_at,reason)
        VALUES (?,?,?,1,'12',datetime('now'),'Written against the guide')`).run(score, item, enrolment);
    owned.scores.push(score);
    const grade = randomUUID();
    const policy = one('select policy_id from gradebooks where id = ?', book)!;
    const revision = 1 + Number(one('select coalesce(max(revision), 0) from grades where enrolment_id = ?', enrolment)!);
    db.prepare(`INSERT INTO grades (id,enrolment_id,policy_id,revision,total_percent,grade,moderation_status)
        VALUES (?,?,?,?,'60','B','pending')`).run(grade, enrolment, policy, revision);
    db.prepare('INSERT INTO grade_inputs (id,grade_id,score_id,applied_weight,maximum_score) VALUES (?,?,?,0,20)')
        .run(randomUUID(), grade, score);

    return grade;
}

/** The brief the learner reads, on its own record so the seeded assignment list stays unchanged. */
function openBrief(db: DatabaseSync, owned: Owned, book: string): string {
    const item = addItem(db, book, 'Readable evidence brief', 'assignment');
    const assignment = randomUUID();
    db.prepare(`INSERT INTO assignments (id,item_id,instructions,opens_at,due_at,closes_at,accepted_formats,max_bytes,late_policy,editable,group_work)
        VALUES (?,?,?,datetime('now','-1 hour'),datetime('now','+3 day'),datetime('now','+4 day'),'["pdf","docx"]',5242880,'{"allow":false}',0,0)`)
        .run(assignment, item, 'Write the bench procedure before the Friday seminar.');
    owned.items.push(item);

    return assignment;
}

/**
 * Hands the sitting in with one written answer.
 *
 * `Assessments/MarkPaper` answers `409` before hand-in, and the submit pipeline is already proven by
 * `exam-review.spec.ts`. What this walk needs is the submitted shape with an answer in front of the marker, so the
 * desk is measured over a script rather than an empty list.
 */
function handInAttempt(db: DatabaseSync, attempt: string): void {
    const asked = one('select id from attempt_questions where attempt_id = ?', attempt)!;
    db.prepare("UPDATE examination_attempts SET submitted_at=datetime('now','-5 minutes'), state='submitted' WHERE id=?").run(attempt);
    db.prepare(`INSERT INTO examination_responses (id,attempt_question_id,revision,answer,saved_at)
        VALUES (?,?,1,'{"value":"Count each reading before the bench stops."}',datetime('now'))`).run(randomUUID(), asked);
}

/** Removes only the rows this walk wrote, so a later shard still sees the seeded week it names. */
function closeFixtures(db: DatabaseSync, owned: Owned) {
    db.prepare('DELETE FROM grade_inputs WHERE grade_id = ?').run(owned.grade);
    db.prepare('DELETE FROM grades WHERE id = ?').run(owned.grade);
    db.prepare('DELETE FROM assignments WHERE id = ?').run(owned.brief);

    for (const score of owned.scores) {
        db.prepare('DELETE FROM assessment_scores WHERE id = ?').run(score);
    }

    for (const item of owned.items) {
        db.prepare('DELETE FROM assessment_items WHERE id = ?').run(item);
    }
}

test('the evidence desks keep a record readable at phone width', async ({ page, browser }, info) => {
    test.skip(info.project.name !== 'phone', 'the flagged widths are phone widths');
    const project = info.project.name;
    const learner = `exam-learner-${project}`;
    const title = `Readable evidence ${project}`;
    const { db, exam } = sitting(title);
    const book = demoBook();
    const owned: Owned = { grade: '', brief: '', items: [], scores: [] };
    owned.grade = freezeResult(db, owned, book, learnerSeat(db, learner));
    owned.brief = openBrief(db, owned, book);
    const reviewer = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });
    const officer = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });

    try {
        await openHall(page, learner);
        const attempt = await sitThePaper(page, title);
        await verifyReadableDesks(page, '/attempts/:attempt');
        await handInAttempt(db, attempt);
        await openDesk(page, `/assignments/${owned.brief}`);
        await verifyReadableDesks(page, '/assignments/:assignment');
        await signInTo(reviewer, `exam-reviewer-${project}`, /\/lecturer\/overview$/);
        await openDesk(reviewer, `/examinations/${exam}/integrity`);
        await verifyReadableDesks(reviewer, '/examinations/:exam/integrity');
        await openDesk(reviewer, `/attempts/${attempt}/review`);
        await verifyReadableDesks(reviewer, '/attempts/:attempt/review');
        await loginAs(officer, `exam-office-${project}`);
        await openDesk(officer, `/grades/${owned.grade}/evidence`);
        await verifyReadableDesks(officer, '/grades/:grade/evidence');
    } finally {
        await reviewer.close();
        await officer.close();
        closeFixtures(db, owned);
        db.close();
    }
});
