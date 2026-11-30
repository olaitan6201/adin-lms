import { examDatabase } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';

type Session = { id: string; title: string; learners: number };

test.describe.configure({ timeout: 150_000 });

const DEMO_OFFERING = 'DEMO-CSC101-2026-1';

function offeringId(db: ReturnType<typeof examDatabase>) {
    return (db.prepare('SELECT id FROM offerings WHERE external_offering_id = ?').get(DEMO_OFFERING) as {
        id: string;
    }).id;
}

/** Mirrors ClassRoster::participants so the desk and the database are checked against the same list. */
function learnerCount(db: ReturnType<typeof examDatabase>, offering: string) {
    return (db.prepare(`SELECT count(*) AS total FROM enrolments e JOIN students s ON s.id = e.student_id
        JOIN users u ON u.id = s.user_id WHERE e.offering_id = ? AND e.status = 'registered'`)
        .get(offering) as { total: number }).total;
}

/** The next class of the seeded offering, still ahead of the clock and therefore unmarked. */
function scheduledSession(db: ReturnType<typeof examDatabase>): Session {
    const offering = offeringId(db);
    const row = db.prepare(`SELECT id, title FROM classes WHERE offering_id = ? AND status <> 'cancelled'
        AND starts_at > datetime('now') ORDER BY starts_at LIMIT 1`).get(offering) as {
        id: string; title: string;
    } | undefined;
    if (!row) {
        throw new Error('The browser fixture has no scheduled class for the demo offering.');
    }

    return { ...row, learners: learnerCount(db, offering) };
}

/**
 * A correction is only possible on a class the desk treats as underway or finished, so the run owns a
 * held class for the same offering instead of moving the scheduled fixture's clock.
 */
function heldSession(db: ReturnType<typeof examDatabase>): Session {
    const offering = offeringId(db);
    const session = { id: randomUUID(), title: 'Register correction rehearsal' };
    db.prepare(`INSERT INTO classes (id, offering_id, title, status, starts_at, ends_at)
        VALUES (?, ?, ?, 'held', datetime('now', '-3 hours'), datetime('now', '-2 hours'))`)
        .run(session.id, offering, session.title);

    return { ...session, learners: learnerCount(db, offering) };
}

function firstLearner(db: ReturnType<typeof examDatabase>, offering: string) {
    return db.prepare(`SELECT u.id, u.full_name AS name FROM enrolments e
        JOIN students s ON s.id = e.student_id JOIN users u ON u.id = s.user_id
        WHERE e.offering_id = ? AND e.status = 'registered' ORDER BY s.id LIMIT 1`).get(offering) as {
        id: string; name: string;
    };
}

/** The run database is shared by every spec in the shard, so marks are written and removed by this test. */
function replaceMark(db: ReturnType<typeof examDatabase>, session: Session, learner: { id: string }) {
    const officer = db.prepare("SELECT id FROM users WHERE email = 'exam-office@demo.example.test'")
        .get() as { id: string };
    db.prepare('DELETE FROM attendance WHERE class_id = ?').run(session.id);
    db.prepare(`INSERT INTO attendance (id, class_id, user_id, status, method, recorded_by, recorded_at)
        VALUES (?, ?, ?, 'present', 'manual', ?, datetime('now'))`)
        .run(randomUUID(), session.id, learner.id, officer.id);
}

function clearMarks(db: ReturnType<typeof examDatabase>, session: Session) {
    db.prepare('DELETE FROM attendance WHERE class_id = ?').run(session.id);
}

function manualMarks(db: ReturnType<typeof examDatabase>, session: string) {
    return db.prepare(`SELECT u.full_name AS name, a.status FROM attendance a
        JOIN users u ON u.id = a.user_id WHERE a.class_id = ? AND a.method = 'manual' ORDER BY u.full_name`)
        .all(session) as { name: string; status: string }[];
}

function code(db: ReturnType<typeof examDatabase>, session: Session) {
    return (db.prepare('SELECT session_code AS value FROM classes WHERE id = ?').get(session.id) as {
        value: string | null;
    }).value;
}

async function openRegister(page: Page, session: Session) {
    await page.goto('/admin/attendance');
    await expect(page.getByRole('heading', { level: 1, name: 'Attendance' })).toBeVisible();
    await page.getByRole('row').filter({ hasText: session.title }).first()
        .getByRole('button', { name: /Register|Plan/ }).press('Enter');
    await expect(page).toHaveURL(new RegExp(`/admin/attendance/${session.id}/register$`));
    await expect(page.getByRole('heading', { name: session.title })).toBeVisible();
    await expect(page.getByText(`${session.learners} editable learners`)).toBeVisible();
}

test('the officer saves a register and the desk persists every manual mark', async ({ page }) => {
    const db = examDatabase();
    const session = scheduledSession(db);
    try {
        clearMarks(db, session);
        await loginOffice(page);
        await openRegister(page, session);
        await page.getByRole('button', { name: 'All present' }).press('Enter');
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Attendance saved.' })).toBeVisible();
        await expect(page.getByRole('heading', { name: session.title })).toHaveCount(0);
        const marks = manualMarks(db, session.id);
        expect(marks).toHaveLength(session.learners);
        expect(marks.every((mark) => mark.status === 'present')).toBe(true);
    } finally {
        clearMarks(db, session);
        db.close();
    }
});

test('the officer must explain a corrected mark before the desk accepts it', async ({ page }) => {
    const db = examDatabase();
    const session = heldSession(db);
    const learner = firstLearner(db, offeringId(db));
    try {
        replaceMark(db, session, learner);
        await loginOffice(page);
        await openRegister(page, session);
        const group = page.getByRole('radiogroup', { name: learner.name });
        await expect(group.getByRole('radio', { name: 'present' })).toBeChecked();
        await group.getByText('absent', { exact: true }).click();
        const reason = page.getByLabel(`Reason for correcting ${learner.name}`);
        await expect(reason).toBeVisible();
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Add a reason for every corrected mark.' })).toBeVisible();
        await reason.fill('Attended the second half only');
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Attendance saved.' })).toBeVisible();
        const corrected = manualMarks(db, session.id).find((row) => row.name === learner.name);
        expect(corrected?.status).toBe('absent');
    } finally {
        clearMarks(db, session);
        db.prepare('DELETE FROM classes WHERE id = ?').run(session.id);
        db.close();
    }
});

test('the officer issues then refreshes the session code without altering the register', async ({ page }) => {
    const db = examDatabase();
    const session = scheduledSession(db);
    try {
        await loginOffice(page);
        await openRegister(page, session);
        const before = manualMarks(db, session.id);
        expect(code(db, session), 'opening a register must leave the code unallocated').toBeNull();
        await page.getByRole('button', { name: 'Issue code' }).press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Session code issued.' })).toBeVisible();
        const issued = code(db, session);
        expect(issued).not.toBeNull();
        await page.getByRole('button', { name: 'Refresh code' }).press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Session code refreshed.' })).toBeVisible();
        expect(code(db, session)).not.toBe(issued);
        expect(manualMarks(db, session.id)).toEqual(before);
    } finally {
        db.close();
    }
});
