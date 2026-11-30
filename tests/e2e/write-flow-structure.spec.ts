import { AUDIT_CORRECTED, auditRows, count, dbAll, one } from './write-flow-db';
import { assertProbe, record, send, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 240_000 });

/**
 * A create has to leave the same trail as a correction: `HierarchyChanges::update()` audited from the
 * start, while `create()` recorded nothing until the `organisation.created` row was added to the shared
 * service. This pins that both halves of the write path are attributable to an actor.
 */
test('structure desk: an administrator-created faculty persists and is audited', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const code = `E2E${Math.floor(Math.random() * 1e6)}`;
    const created = await assertProbe(page, {
        flow: 'structure-faculty', method: 'POST', path: '/admin/structure/records/faculties',
        form: { name: `E2E faculty ${code}`, code }, label: 'create', expect: [302],
    }, 'structure-desktop');
    expect(created.status).toBe(302);

    const rows = dbAll('select id, name from faculties where code = ?', code);
    record(`structure-faculty | persisted row | ${JSON.stringify(rows)}`);
    expect(rows).toHaveLength(1);

    const id = String(rows[0].id);
    record(`structure-faculty | audit rows for create | ${JSON.stringify(auditRows(`faculties:${id}`))}`);
    expect(auditRows(`faculties:${id}`).length, 'a hierarchy create must leave an audit trail like every other write').toBeGreaterThan(0);

    await page.goto('/admin/structure');
    await expect(page.getByRole('heading', { name: /structure/i }).first()).toBeVisible({ timeout: 20_000 });
    const visible = await page.getByText(code, { exact: false }).count();
    record(`structure-faculty | code occurrences on /admin/structure | ${visible}`);
    expect(visible, 'the desk must show the faculty it just stored').toBeGreaterThan(0);
});

test('structure desk: renaming a faculty persists and records before/after', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const code = `RN${Math.floor(Math.random() * 1e6)}`;
    await assertProbe(page, {
        flow: 'structure-faculty', method: 'POST', path: '/admin/structure/records/faculties',
        form: { name: `E2E faculty ${code}`, code }, label: 'create for rename', expect: [302],
    }, 'structure-desktop');
    const id = one('select id from faculties where code = ?', code)!;
    await assertProbe(page, {
        flow: 'structure-faculty-rename', method: 'PATCH', path: `/admin/structure/records/faculties/${id}`,
        form: { name: `E2E renamed ${code}`, code }, label: 'rename', expect: [302],
    }, 'structure-desktop');

    const name = one('select name from faculties where id = ?', id);
    const actions = auditRows(`faculties:${id}`).map((row) => String(row.action));
    record(`structure-faculty-rename | name=${name} audit=${JSON.stringify(actions)}`);
    expect(name).toBe(`E2E renamed ${code}`);
    expect(actions, 'a hierarchy correction must leave an audit trail').toContain(AUDIT_CORRECTED);
});

test('structure desk: validation rejects duplicates, missing parents and oversize text', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = `${Math.floor(Math.random() * 1e5)}`;
    const code = `DUP${suffix}`;
    await assertProbe(page, {
        flow: 'structure-seed', method: 'POST', path: '/admin/structure/records/faculties',
        form: { name: 'first', code }, label: 'seed faculty', expect: [302],
    }, 'structure-desktop');
    const cases: Probe[] = [
        { flow: 'structure-dup', method: 'POST', path: '/admin/structure/records/faculties', form: { name: 'second', code }, label: 'duplicate code', expect: [422] },
        { flow: 'structure-missing-parent', method: 'POST', path: '/admin/structure/records/departments', form: { name: 'no faculty', code: `NF${suffix}` }, label: 'department without faculty_id', expect: [422] },
        { flow: 'structure-oversize', method: 'POST', path: '/admin/structure/records/faculties', form: { name: 'x'.repeat(4000), code: `OV${suffix}` }, label: '4000-char name', expect: [422] },
        { flow: 'structure-baduuid', method: 'POST', path: '/admin/structure/records/departments', form: { name: 'bad parent', code: `BP${suffix}`, faculty_id: 'not-a-uuid' }, label: 'malformed faculty uuid', expect: [422] },
        { flow: 'structure-ghostuuid', method: 'POST', path: '/admin/structure/records/departments', form: { name: 'ghost parent', code: `GP${suffix}`, faculty_id: randomUUID() }, label: 'valid-shaped unknown uuid', expect: [422] },
        { flow: 'structure-badkind', method: 'POST', path: '/admin/structure/records/colours', form: { name: 'nope', code: 'NOPE' }, label: 'unknown kind', expect: [404] },
    ];
    for (const probe of cases) {
        const outcome = await send(page, probe);
        verdict(probe, outcome, 'structure-desktop');
        expect(outcome.status, `${probe.flow} (${probe.label}) -> ${outcome.status} body=${outcome.body}`).toBe(probe.expect[0]);
    }
    expect(count("select count(*) as total from faculties where code like 'OV%'")).toBe(0);
    expect(count("select count(*) as total from departments where code like 'NF%' or code like 'BP%' or code like 'GP%'")).toBe(0);
    expect(count("select count(*) as total from faculties where code = 'NOPE'")).toBe(0);
});
