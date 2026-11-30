import { attendanceAuditRows, attendanceRows, AUDIT_ATTENDANCE, demoLearners, dropClass, newClass } from './write-flow-db';
import { assertProbe, record, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';

test.describe.configure({ timeout: 300_000 });

const reasonless = (status: string) => ({ status });

/** Flattens the register payload the desk posts: marks[<user>][status] and marks[<user>][reason]. */
function markForm(marks: Record<string, { reason?: string; status: string }>) {
    const form: Record<string, string> = {};
    for (const [user, mark] of Object.entries(marks)) {
        form[`marks[${user}][status]`] = mark.status;
        form[`marks[${user}][reason]`] = mark.reason ?? '';
    }

    return form;
}

function saveProbe(session: string, marks: Record<string, { reason?: string; status: string }>, label: string, expectStatus = 302): Probe {
    return {
        flow: 'attendance-register',
        method: 'POST',
        path: `/admin/attendance/${session}/register`,
        form: markForm(marks),
        label,
        expect: [expectStatus],
    };
}

test('attendance register HTTP: a two-learner save persists both marks and audits each once', async ({ page }) => {
    const [first, second] = demoLearners(2);
    const session = newClass('held', -3);
    try {
        await loginAs(page, 'exam-office-desktop');
        await assertProbe(page, saveProbe(session, { [first.id]: reasonless('present'), [second.id]: reasonless('excused') }, 'two marks'), 'exam-office-desktop');
        const rows = attendanceRows(session);
        record(`attendance-http | after first save | ${JSON.stringify(rows)}`);
        expect(rows).toHaveLength(2);
        expect(rows.map((row) => `${row.user_id}:${row.status}`).sort()).toEqual(
            [`${first.id}:present`, `${second.id}:excused`].sort(),
        );
        const audit = attendanceAuditRows(session);
        expect(audit).toHaveLength(2);
        expect([...new Set(audit.map((entry) => entry.action))]).toEqual([AUDIT_ATTENDANCE]);
    } finally {
        dropClass(session);
    }
});

test('attendance register HTTP: replaying the identical save changes nothing and writes no new audit', async ({ page }) => {
    const [first, second] = demoLearners(2);
    const marks = { [first.id]: reasonless('present'), [second.id]: reasonless('excused') };
    const session = newClass('held', -3);
    try {
        await loginAs(page, 'exam-office-desktop');
        await assertProbe(page, saveProbe(session, marks, 'first save'), 'exam-office-desktop');
        const before = attendanceAuditRows(session);
        await assertProbe(page, saveProbe(session, marks, 'identical replay'), 'exam-office-desktop');
        const rows = attendanceRows(session);
        record(`attendance-http | identical replay | rows=${rows.length} audit=${attendanceAuditRows(session).length}`);
        expect(rows).toHaveLength(2);
        expect(attendanceAuditRows(session), 'an unchanged mark must not be re-audited').toHaveLength(before.length);
    } finally {
        dropClass(session);
    }
});

test('attendance register HTTP: correcting a recorded mark without a reason is refused and leaves it alone', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('held', -3);
    try {
        await loginAs(page, 'exam-office-desktop');
        await assertProbe(page, saveProbe(session, { [first.id]: reasonless('present') }, 'record present'), 'exam-office-desktop');
        await assertProbe(page, saveProbe(session, { [first.id]: reasonless('absent') }, 'correction with no reason', 422), 'exam-office-desktop');
        const rows = attendanceRows(session);
        const audit = attendanceAuditRows(session);
        record(`attendance-http | unexplained correction | ${JSON.stringify({ rows, audit })}`);
        expect(rows).toHaveLength(1);
        expect(String(rows[0].status), 'the refused correction must not move the stored mark').toBe('present');
        expect(audit, 'a refused write must not add an audit entry').toHaveLength(1);
    } finally {
        dropClass(session);
    }
});

test('attendance register HTTP: a correction with a reason persists and the audit keeps the reason', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('held', -3);
    try {
        await loginAs(page, 'exam-office-desktop');
        await assertProbe(page, saveProbe(session, { [first.id]: reasonless('present') }, 'record present'), 'exam-office-desktop');
        await assertProbe(
            page,
            saveProbe(session, { [first.id]: { status: 'absent', reason: 'Attended the second half only' } }, 'explained correction'),
            'exam-office-desktop',
        );
        const rows = attendanceRows(session);
        const audit = attendanceAuditRows(session);
        record(`attendance-http | explained correction | ${JSON.stringify({ rows, audit })}`);
        expect(rows).toHaveLength(1);
        expect(String(rows[0].status)).toBe('absent');
        expect(audit).toHaveLength(2);
        const latest = audit.at(-1)!;
        expect(String(latest.before)).toBe('present');
        expect(String(latest.after)).toBe('absent');
        expect(String(latest.reason)).toBe('Attended the second half only');
    } finally {
        dropClass(session);
    }
});
