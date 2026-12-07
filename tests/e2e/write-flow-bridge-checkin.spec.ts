import { attendanceRows, dropClass, newClass, one } from './write-flow-db';
import { assertProbe, record, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';

test.describe.configure({ timeout: 300_000 });

const role = 'exam-office-desktop';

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
