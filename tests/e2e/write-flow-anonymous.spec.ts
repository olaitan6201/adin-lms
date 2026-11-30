import { count, dbAll } from './write-flow-db';
import { record, send, verdict, type Probe } from './write-flow-http';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 120_000 });

/**
 * Anonymous writes must be refused at the authentication boundary and must not reach the domain service.
 * 302 is the browser redirect to /login, 401 the JSON denial, 419 a CSRF failure that happens first.
 */
test('anonymous writes to the admin and operations surfaces are refused without side effects', async ({ page }) => {
    await page.goto('/login');
    const facultyCode = `GHOST${Math.floor(Math.random() * 1e6)}`;
    const probes: Probe[] = [
        { flow: 'authz-anon', method: 'POST', path: '/admin/structure/records/faculties', form: { name: 'Ghost faculty', code: facultyCode }, label: 'structure create', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'POST', path: '/admin/cbt/questions', form: {}, label: 'cbt question', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'POST', path: '/operations/branding', form: {}, label: 'branding', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'POST', path: '/admin/communication/announcements', form: { body: 'hi' }, label: 'announcement', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'POST', path: '/accounts', form: { email: 'ghost@example.test', full_name: 'Ghost' }, label: 'account create', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'POST', path: '/operations/privacy/cases', form: {}, label: 'privacy case', expect: [302, 401, 419] },
        { flow: 'authz-anon', method: 'DELETE', path: `/accounts/${randomUUID()}/access/${randomUUID()}`, form: {}, label: 'grant revoke', expect: [302, 401, 419] },
    ];
    for (const probe of probes) {
        const outcome = await send(page, probe);
        const pass = verdict(probe, outcome, 'anonymous');
        expect(pass, `${probe.label} anonymous -> ${outcome.status} ${outcome.body}`).toBeTruthy();
    }

    const ghostFaculty = count('select count(*) as total from faculties where code = ?', facultyCode);
    const ghostUser = count("select count(*) as total from users where email = 'ghost@example.test'");
    record(`authz-anon | rows after refused writes | faculties=${JSON.stringify(dbAll('select code from faculties where code = ?', facultyCode))} users=${ghostUser}`);
    expect(ghostFaculty, 'a refused anonymous create must leave no faculty row').toBe(0);
    expect(ghostUser, 'a refused anonymous create must leave no account row').toBe(0);
});
