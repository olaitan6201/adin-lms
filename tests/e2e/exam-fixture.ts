import { expect, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { realpathSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import { DatabaseSync } from 'node:sqlite';

export function examDatabase() {
    const run = realpathSync(process.env.PORTAL_E2E_RUN!);
    if (!run.startsWith(realpathSync('.agent-work/browser-tests') + sep + 'run-')) {
        throw new Error('Disposable browser database required.');
    }
    const db = new DatabaseSync(realpathSync(resolve(run, 'portal.sqlite')));
    // The served application holds the same file with the journal mode it is seeded in, so a fixture
    // write waits for that lock instead of aborting the spec with SQLITE_BUSY.
    db.exec('PRAGMA busy_timeout = 8000');

    return db;
}

export function examItem(db: DatabaseSync, title: string, maximumScore: string): string {
    const id = randomUUID();
    // The offering code is stable; seeded item titles are renamed by other specs, so lookups join through the gradebook.
    // A hand-inserted item carries the stamps the model would write: an untimestamped row sorts ahead of every
    // seeded one in SQLite, so a lookup by "the oldest item in the book" silently finds this fixture instead.
    db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score,created_at,updated_at)
        SELECT ?,g.id,?,'exam',0,?,datetime('now'),datetime('now') FROM gradebooks g JOIN offerings o ON o.id=g.offering_id
        WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(id, title, maximumScore);
    return id;
}

/** The conditions a sitting runs under, as the hall stores them. */
export const visibilityOnly = '{"observe_visibility":true}';

function openExam(db: DatabaseSync, title: string, securityPolicy: string): string {
    const exam = randomUUID();
    db.prepare(`INSERT INTO examinations (id,item_id,opens_at,closes_at,duration_seconds,max_attempts,shuffle_options,security_policy)
        VALUES (?,?,datetime('now','-1 hour'),datetime('now','+1 hour'),600,1,0,?)`).run(exam, examItem(db, title, '10'), securityPolicy);

    return exam;
}

/**
 * File one question and schedule it as the sitting's whole paper.
 *
 * `StartAttempt` generates the paper inside the start itself, and a sitting with no slots is refused there —
 * so a hall door studied through `Sit now` needs a question behind it, unlike the hand-seated attempt below.
 * The bank is named after the examination because one run database serves every spec and a bank is unique
 * per course and topic.
 */
function filedPaper(db: DatabaseSync, exam: string) {
    const bank = randomUUID();
    const question = randomUUID();
    db.prepare('INSERT INTO question_banks (id,course_id,topic) SELECT ?,id,? FROM courses WHERE code=?')
        .run(bank, `Browser sitting ${exam.slice(0, 8)}`, 'DEMO-CSC101');
    db.prepare('INSERT INTO questions (id,bank_id) VALUES (?,?)').run(question, bank);
    db.prepare(`INSERT INTO question_versions (id,question_id,revision,kind,prompt,options,marking_key)
        VALUES (?,?,1,'essay','Describe the loop you would write for this bench.','[]','{}')`).run(randomUUID(), question);
    db.prepare('INSERT INTO exam_slots (id,exam_id,position,question_id,points) VALUES (?,?,1,?,5)').run(randomUUID(), exam, question);
}

export function paper(login: string, securityPolicy: string = visibilityOnly) {
    const db = examDatabase();
    const exam = openExam(db, 'Visibility paper', securityPolicy);
    const attempt = randomUUID();
    db.prepare(`INSERT INTO examination_attempts (id,exam_id,enrolment_id,ordinal,started_at,expires_at,state)
        SELECT ?,?,e.id,1,datetime('now'),datetime('now','+10 minutes'),'active' FROM enrolments e
        JOIN offerings o ON e.offering_id=o.id JOIN students s ON s.id=e.student_id JOIN users u ON u.id=s.user_id
        WHERE e.status='registered' AND o.external_offering_id='DEMO-CSC101-2026-1' AND u.email=?`).run(attempt, exam, `${login}@demo.example.test`);
    return { db, attempt, exam };
}

/**
 * A sitting no one has opened yet, so `Sit now` on the learner's own hall is what writes the attempt.
 *
 * `paper` seats a candidate by hand because the conditions it studies are about a running paper; a rule the
 * start door enforces — reading the conditions, accepting a SEB attestation — can only be met by a learner who
 * actually goes through that door. The title is the row's, so a spec finds its own paper among the others the
 * same account holds.
 */
export function sitting(title: string, securityPolicy: string = visibilityOnly) {
    const db = examDatabase();
    const exam = openExam(db, title, securityPolicy);
    filedPaper(db, exam);

    return { db, exam, title };
}

export async function loginWithPassword(page: Page, login: string) {
    await page.goto('/login');
    await page.locator('input[name=email]').fill(`${login}@demo.example.test`);
    await page.locator('input[name=password]').fill('password');
    await page.locator('input[name=password]').press('Enter');
}

export async function openPaper(page: Page, login: string, attempt: string) {
    await loginWithPassword(page, login);
    await expect(page).toHaveURL(/\/student\/overview$/);
    await page.goto(`/attempts/${attempt}`);
    await expect(page.getByLabel('Exam conditions')).toContainText('records when the page becomes hidden');
}

/** The hall renders one row for each layout, so only the control a candidate can actually see is pressed. */
export function hallControl(page: Page, label: string) {
    return page.locator(`button[aria-label="${label}"]:visible`);
}

/** The learner's own exam hall, with their sign-in already landed. */
export async function openHall(page: Page, login: string) {
    await loginWithPassword(page, login);
    await expect(page).toHaveURL(/\/student\/overview$/);
    await page.goto('/student/exams');
}

/**
 * Read the conditions the way a candidate does, and wait for the acknowledgement to land.
 *
 * The accept press is a request, and the hall it returns remounts each row. Pressing `Sit now` while that visit
 * is still in flight therefore writes a refusal the incoming render immediately clears, which reads as a paper
 * that never answered.
 */
export async function acceptConditions(page: Page, title: string): Promise<void> {
    const acknowledged = page.waitForResponse(response => response.url().endsWith('/acknowledge') && response.status() === 204);
    await hallControl(page, `Accept the conditions — ${title}`).click();
    await acknowledged;
    await expect(hallControl(page, `Conditions accepted — ${title}`)).toBeVisible();
}

/**
 * Sit a paper through the doors a candidate uses: read the conditions, press `Sit now`, follow the redirect.
 *
 * `sitting` leaves the attempt unstarted precisely so these two presses are the server's own — the reading is
 * what `StartAttempt` demands before it will write a row, and the attempt id returned here is the one that
 * press created rather than one a fixture chose.
 */
export async function sitThePaper(page: Page, title: string): Promise<string> {
    await acceptConditions(page, title);
    await hallControl(page, `Sit now — ${title}`).click();
    // A refused start never navigates: the hall keeps its row and prints the sentence the server sent.
    const refused = page.locator('[role=group]').filter({ hasText: 'Check your entries' }).first();
    const attempt = await page.waitForURL(/\/attempts\/[0-9a-f-]+$/, { timeout: 20_000 })
        .then(() => new URL(page.url()).pathname.split('/').pop()!)
        .catch(async () => {
            const said = await refused.innerText().catch(() => `nothing but a paper that never opened`);

            throw new Error(`"${title}" refused its own start: ${said.replace(/\s+/g, ' ')}`);
        });

    return attempt;
}

/** Makes the tab hidden the way a real departure does, so the page's own listener answers it. */
export async function hide(page: Page) {
    await page.evaluate(() => {
        Object.defineProperty(document, 'hidden', { configurable: true, value: true });
        document.dispatchEvent(new Event('visibilitychange'));
    });
}

/** Collects the kind of every observation the hall answered, so a later check cannot race its response. */
export function observed(page: Page, attempt: string) {
    const events: string[] = [];
    page.on('response', response => {
        if (response.url().endsWith(`/attempts/${attempt}/visibility-signal`) && response.status() === 204) {
            events.push(response.request().postDataJSON().event);
        }
    });

    return events;
}

export function questions(db: DatabaseSync, topic: string) {
    const bank = randomUUID();
    db.prepare("INSERT INTO question_banks (id,course_id,topic) SELECT ?,id,? FROM courses WHERE code='DEMO-CSC101'").run(bank, topic);
    return ['First prompt', 'Second prompt'].map(prompt => {
        const q = randomUUID();
        const version = randomUUID();
        db.prepare('INSERT INTO questions (id,bank_id) VALUES (?,?)').run(q, bank);
        db.prepare(`INSERT INTO question_versions (id,question_id,revision,kind,prompt) VALUES (?,?,1,'essay',?)`).run(version, q, prompt);
        return version;
    });
}
