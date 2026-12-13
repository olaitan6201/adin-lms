import { attendanceRows, count, demoLearners, dropClass, newClass } from './write-flow-db';
import { assertProbe, send, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';

test.describe.configure({ timeout: 240_000 });

function facultyProbe(code: string, label: string): Probe {
    return {
        flow: 'authz-structure',
        method: 'POST',
        path: '/admin/structure/records/faculties',
        form: { name: label, code },
        label: `${label.toLowerCase()} creates a faculty`,
        expect: [403],
    };
}

test('a lecturer is refused before the hierarchy writer runs', async ({ page }) => {
    await loginAs(page, 'lecturer');
    const code = `LEC${Math.floor(Math.random() * 1e5)}`;
    await assertProbe(page, facultyProbe(code, 'Lecturer faculty'), 'lecturer');
    expect(count('select count(*) as total from faculties where code = ?', code)).toBe(0);
});

test('a quality assurance officer is refused before the hierarchy writer runs', async ({ page }) => {
    await loginAs(page, 'quality-desk-desktop');
    const code = `QA${Math.floor(Math.random() * 1e5)}`;
    await assertProbe(page, facultyProbe(code, 'QA faculty'), 'quality-desk-desktop');
    expect(count('select count(*) as total from faculties where code = ?', code)).toBe(0);
});

test('an examination officer is refused on the academic hierarchy they do not manage', async ({ page }) => {
    await loginAs(page, 'exam-office-desktop');
    const code = `EXO${Math.floor(Math.random() * 1e5)}`;
    await assertProbe(page, facultyProbe(code, 'Exam officer faculty'), 'exam-office-desktop');
    expect(count('select count(*) as total from faculties where code = ?', code)).toBe(0);
});

/**
 * The whole /admin/attendance prefix sits behind can:view-admin-assessments (examinations.manage), so an
 * officer who holds no assessment authority is refused on both the register read and the register write.
 * The desk has no index route, so both probes use the session register a person is actually taken to.
 */
test('an officer without examinations.manage is refused the attendance desk', async ({ page }) => {
    const learner = demoLearners(1)[0];
    const session = newClass('held', -2);
    try {
        await loginAs(page, 'quality-desk-desktop');
        const read: Probe = {
            flow: 'authz-attendance-view', method: 'GET', path: `/admin/attendance/${session}/register`,
            label: 'quality officer reads the register', expect: [403],
        };
        const readOutcome = await send(page, read);
        expect(verdict(read, readOutcome, 'quality-desk-desktop'), `attendance register read -> ${readOutcome.status}`).toBeTruthy();

        const write: Probe = {
            flow: 'authz-attendance-write', method: 'POST', path: `/admin/attendance/${session}/register`,
            form: { [`marks[${learner.id}][status]`]: 'present' },
            label: 'quality officer posts a register', expect: [403],
        };
        const writeOutcome = await send(page, write);
        expect(verdict(write, writeOutcome, 'quality-desk-desktop'), `attendance register write -> ${writeOutcome.status}`).toBeTruthy();
        expect(attendanceRows(session), 'a refused register write must leave no mark').toHaveLength(0);
    } finally {
        dropClass(session);
    }
});

test('a lecturer cannot use the examination-office question writer', async ({ page }) => {
    await loginAs(page, 'lecturer');
    const before = count('select count(*) as total from questions');
    const probe: Probe = {
        flow: 'authz-cbt-writer', method: 'POST', path: '/admin/cbt/questions',
        form: { topic: 'Lecturer topic', kind: 'essay', prompt: 'Written by a lecturer?' },
        label: 'lecturer authors a bank question', expect: [403],
    };
    await assertProbe(page, probe, 'lecturer');
    expect(count('select count(*) as total from questions'), 'a refused question write must add no question').toBe(before);
});
