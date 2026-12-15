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
    db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score)
        SELECT ?,g.id,?,'exam',0,? FROM gradebooks g JOIN offerings o ON o.id=g.offering_id
        WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(id, title, maximumScore);
    return id;
}

/** The conditions a sitting runs under, as the hall stores them. */
export const visibilityOnly = '{"observe_visibility":true}';

export function paper(login: string, securityPolicy: string = visibilityOnly) {
    const db = examDatabase();
    const item = examItem(db, 'Visibility paper', '10');
    const exam = randomUUID();
    const attempt = randomUUID();
    db.prepare(`INSERT INTO examinations (id,item_id,opens_at,closes_at,duration_seconds,max_attempts,shuffle_options,security_policy)
        VALUES (?,?,datetime('now','-1 hour'),datetime('now','+1 hour'),600,1,0,?)`).run(exam, item, securityPolicy);
    db.prepare(`INSERT INTO examination_attempts (id,exam_id,enrolment_id,ordinal,started_at,expires_at,state)
        SELECT ?,?,e.id,1,datetime('now'),datetime('now','+10 minutes'),'active' FROM enrolments e
        JOIN offerings o ON e.offering_id=o.id JOIN students s ON s.id=e.student_id JOIN users u ON u.id=s.user_id
        WHERE e.status='registered' AND o.external_offering_id='DEMO-CSC101-2026-1' AND u.email=?`).run(attempt, exam, `${login}@demo.example.test`);
    return { db, attempt, exam };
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
