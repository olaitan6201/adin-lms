import { attendanceRows, demoLearners, dropClass, newClass, one, sessionCode } from './write-flow-db';
import { assertProbe, record, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';

test.describe.configure({ timeout: 300_000 });

const role = 'exam-office-desktop';

const CODE_PATTERN = /^DEMOCSC101-[A-Z0-9]{6}$/;

/** A signed JSON check-in, so the HMAC branch of ProviderAttendanceRequest is the thing under test. */
async function bridgeFetch(page: import('@playwright/test').Page, offering: string, session: string, signature: string) {
    const path = `/learning-bridge/offerings/${offering}/classes/${session}/check-ins`;
    const response = await page.request.fetch(path, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Learning-Timestamp': String(Math.floor(Date.now() / 1000)),
            'X-Learning-Signature': signature,
        },
        data: JSON.stringify({ external_student_id: 'DEMO-ADA' }),
        maxRedirects: 0,
        failOnStatusCode: false,
    });

    return { status: response.status(), body: (await response.text()).slice(0, 300) };
}

test('session code: opening the register allocates a code and a revisit keeps the same one', async ({ page }) => {
    const session = newClass('held', -2);
    try {
        await loginAs(page, role);
        await page.goto(`/admin/attendance/${session}/register`);
        await expect(page.getByRole('heading', { name: 'Manual session code' })).toBeVisible({ timeout: 20_000 });
        const shown = (await page.locator('output').first().textContent())?.trim() ?? '';
        const stored = sessionCode(session);
        record(`session-code | first open | shown=${shown} stored=${stored}`);
        expect(shown, 'the desk must show the allocated code').toMatch(CODE_PATTERN);
        expect(stored).toBe(shown);

        await page.goto(`/admin/attendance/${session}/register`);
        expect(sessionCode(session), 'revisiting the register must not re-roll the code').toBe(stored);
    } finally {
        dropClass(session);
    }
});

test('session code: rotating replaces the code, keeps the course prefix and leaves the register alone', async ({ page }) => {
    const [first] = demoLearners(1);
    const session = newClass('held', -2);
    try {
        await loginAs(page, role);
        await page.goto(`/admin/attendance/${session}/register`);
        await page.getByRole('radiogroup', { name: first.name }).getByText('present', { exact: true }).click();
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Attendance saved.' })).toBeVisible({ timeout: 20_000 });
        const before = sessionCode(session);
        const marks = attendanceRows(session);

        await page.goto(`/admin/attendance/${session}/register`);
        await page.getByRole('button', { name: 'Refresh code' }).press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Session code refreshed.' })).toBeVisible({ timeout: 20_000 });
        const after = sessionCode(session);
        const shown = (await page.locator('output').first().textContent())?.trim() ?? '';
        record(`session-code | rotate | before=${before} after=${after} shown=${shown}`);
        expect(after).toMatch(CODE_PATTERN);
        expect(after, 'a rotation must produce a different code').not.toBe(before);
        expect(attendanceRows(session), 'rotating a code must not touch the saved marks').toEqual(marks);
    } finally {
        dropClass(session);
    }
});

test('session code: a rotation of a live code is audited', async ({ page }) => {
    const session = newClass('held', -2);
    try {
        await loginAs(page, role);
        await page.goto(`/admin/attendance/${session}/register`);
        const before = sessionCode(session);
        await assertProbe(
            page,
            { flow: 'session-code', method: 'POST', path: `/admin/attendance/${session}/code`, label: 'rotate live code', expect: [302] },
            role,
        );
        const after = sessionCode(session);
        expect(after).toMatch(CODE_PATTERN);
        expect(after).not.toBe(before);
        const audited = one('select count(*) from audit_logs where subject_key = ?', `classes:${session}`);
        record(`session-code | audit after rotate | classes:${session} = ${audited}`);
        expect(Number(audited), 'DEFECT WF-05: App\\Services\\Learning\\SessionCodes::rotate() (app/Services/Learning/SessionCodes.php:23-30) replaces a live check-in code with forceFill/save and writes no AuditLog, so an invalidated code cannot be traced to the officer who rotated it').toBeGreaterThan(0);
    } finally {
        dropClass(session);
    }
});

test('session code: a cancelled class is never given a code and cannot be rotated', async ({ page }) => {
    const session = newClass('cancelled', -2);
    try {
        await loginAs(page, role);
        await page.goto(`/admin/attendance/${session}/register`);
        await expect(page.getByRole('heading', { name: 'Manual session code' })).toHaveCount(0);
        expect(sessionCode(session), 'SessionCodes::ensure() must not allocate for a cancelled class').toBeNull();
        await assertProbe(
            page,
            { flow: 'session-code', method: 'POST', path: `/admin/attendance/${session}/code`, label: 'rotate cancelled code', expect: [409] },
            role,
        );
    } finally {
        dropClass(session);
    }
});

test('bridge check-in: a forged or unsigned provider post is refused and records nothing', async ({ page }) => {
    const offering = one('select id from offerings where external_offering_id = ?', 'DEMO-CSC101-2026-1')!;
    const session = newClass('held', -2);
    const formProbe: Probe = {
        flow: 'bridge-checkin',
        method: 'POST',
        path: `/learning-bridge/offerings/${offering}/classes/${session}/check-ins`,
        form: { external_student_id: 'DEMO-ADA' },
        label: 'form-encoded check-in',
        expect: [403],
    };
    try {
        await loginAs(page, role);
        await assertProbe(page, formProbe, role);
        const unsigned = await bridgeFetch(page, offering, session, '');
        verdict({ ...formProbe, label: 'json check-in without a signature' }, unsigned, role);
        expect(unsigned.status).toBe(403);
        const forged = await bridgeFetch(page, offering, session, 'f'.repeat(64));
        verdict({ ...formProbe, label: 'json check-in with a forged signature' }, forged, role);
        expect(forged.status).toBe(403);
        const rows = attendanceRows(session);
        record(`bridge-checkin | rows after refusals | ${JSON.stringify(rows)}`);
        expect(rows, 'a refused check-in must not create an attendance row').toHaveLength(0);
    } finally {
        dropClass(session);
    }
});
