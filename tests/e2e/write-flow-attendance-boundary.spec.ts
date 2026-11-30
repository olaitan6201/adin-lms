import { attendanceAuditRows, attendanceRows, demoLearners, dropClass, newClass } from './write-flow-db';
import { assertProbe, record, send, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 300_000 });

const role = 'exam-office-desktop';

function registerPath(session: string) {
    return `/admin/attendance/${session}/register`;
}

function probe(label: string, form: Record<string, string>, session: string): Probe {
    return { flow: 'attendance-boundary', method: 'POST', path: registerPath(session), form, label, expect: [422] };
}

/**
 * Every rejected payload must answer 422 (not 500) and leave the register untouched, because the desk
 * posts the whole selection and a partial write would silently corrupt a class register.
 */
test('attendance register boundary: malformed payloads are refused with 422 and write nothing', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('held', -3);
    const oversized = Object.fromEntries(
        Array.from({ length: 205 }, () => [randomUUID(), 'present']).map(([id, status]) => [`marks[${id}][status]`, status]),
    );
    const probes: Probe[] = [
        { ...probe('marks key absent', {}, session), expect: [422] },
        probe('blank status', { [`marks[${first.id}][status]`]: '' }, session),
        probe('status outside the enum', { [`marks[${first.id}][status]`]: 'late' }, session),
        probe('learner not registered on the offering', { [`marks[${randomUUID()}][status]`]: 'present' }, session),
        probe('mark submitted as a scalar', { [`marks[${first.id}]`]: 'present' }, session),
        probe('two-character reason', { [`marks[${first.id}][status]`]: 'absent', [`marks[${first.id}][reason]`]: 'ab' }, session),
        probe('600-character reason', { [`marks[${first.id}][status]`]: 'absent', [`marks[${first.id}][reason]`]: 'x'.repeat(600) }, session),
        { ...probe('more than the 200 accepted marks', oversized, session), expect: [422, 413] },
    ];
    try {
        await loginAs(page, role);
        const outcomes: string[] = [];
        for (const attempt of probes) {
            const outcome = await send(page, attempt);
            outcomes.push(`${attempt.label}=${outcome.status}`);
            verdict(attempt, outcome, role);
            expect(outcome.status, `${attempt.label} must be refused with 422, not ${outcome.status}: ${outcome.body}`).toBe(422);
        }
        record(`attendance-boundary | ${outcomes.join(' ')}`);
        const rows = attendanceRows(session);
        record(`attendance-boundary | rows after every refusal | ${JSON.stringify(rows)}`);
        expect(rows, 'no rejected payload may create an attendance row').toHaveLength(0);
        expect(attendanceAuditRows(session), 'no rejected payload may be audited').toHaveLength(0);
    } finally {
        dropClass(session);
    }
});

test('attendance register boundary: a cancelled class refuses marks and says so', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('cancelled', -3);
    try {
        await loginAs(page, role);
        await assertProbe(page, probe('valid mark on a cancelled class', { [`marks[${first.id}][status]`]: 'present' }, session), role);
        const rows = attendanceRows(session);
        record(`attendance-cancelled | rows | ${JSON.stringify(rows)}`);
        expect(rows, 'a cancelled class must stay unmarked').toHaveLength(0);
    } finally {
        dropClass(session);
    }
});

test('attendance register boundary: a signed-out post cannot write a register', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('held', -3);
    try {
        await page.goto('/login');
        await assertProbe(
            page,
            {
                flow: 'attendance-anonymous',
                method: 'POST',
                path: registerPath(session),
                form: { [`marks[${first.id}][status]`]: 'present' },
                label: 'signed-out register save',
                expect: [302, 401, 419],
            },
            'anonymous',
        );
        const rows = attendanceRows(session);
        record(`attendance-anonymous | rows | ${JSON.stringify(rows)}`);
        expect(rows, 'an unauthenticated post must not record attendance').toHaveLength(0);
    } finally {
        dropClass(session);
    }
});
