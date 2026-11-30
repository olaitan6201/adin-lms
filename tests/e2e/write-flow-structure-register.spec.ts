import { AUDIT_CREATED, auditRows, count, dbAll, one } from './write-flow-db';
import { assertProbe, record, send, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 240_000 });

/** StructureRegister::persist() audits every create, unlike the legacy hierarchy writer. */
test('structure register: a created programme persists and is audited once', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 8).toUpperCase();
    await assertProbe(page, {
        flow: 'register-programme', method: 'POST', path: '/admin/structure/register/shared-programmes',
        form: { code: `REG${suffix}`, name: `E2E register programme ${suffix}` },
        label: 'create programme', expect: [302],
    }, 'structure-desktop');

    const rows = dbAll('select id, code, name, revision_number from academic_programmes where code = ?', `REG${suffix}`);
    record(`register-programme | row | ${JSON.stringify(rows)}`);
    expect(rows).toHaveLength(1);
    const actions = auditRows(`academic_programmes:${String(rows[0].id)}`).map((row) => String(row.action));
    record(`register-programme | audit for created register row | ${JSON.stringify(actions)}`);
    expect(actions, 'the register audits a create exactly once').toEqual([AUDIT_CREATED]);
});

test('structure register: a level under the new programme persists', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 8).toUpperCase();
    await assertProbe(page, {
        flow: 'register-programme', method: 'POST', path: '/admin/structure/register/shared-programmes',
        form: { code: `REG${suffix}`, name: `E2E register programme ${suffix}` },
        label: 'create parent programme', expect: [302],
    }, 'structure-desktop');
    const programmeId = one('select id from academic_programmes where code = ?', `REG${suffix}`)!;
    await assertProbe(page, {
        flow: 'register-level', method: 'POST', path: '/admin/structure/register/programme-levels',
        form: { academic_programme_id: programmeId, code: `LVL${suffix}`, label: `Level ${suffix}`, position: 1 },
        label: 'create a level under the new programme', expect: [302],
    }, 'structure-desktop');

    const levels = dbAll('select id, position, label from programme_levels where code = ?', `LVL${suffix}`);
    record(`register-level | row | ${JSON.stringify(levels)}`);
    expect(levels).toHaveLength(1);
    expect(Number(levels[0].position)).toBe(1);
});

test('structure register: unknown kinds and orphan children are refused without side effects', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 6).toUpperCase();
    const cases: Probe[] = [
        { flow: 'register-badkind', method: 'POST', path: '/admin/structure/register/not-a-kind', form: { code: `BK${suffix}`, name: 'nope' }, label: 'unknown register kind', expect: [404] },
        { flow: 'register-missing-parent', method: 'POST', path: '/admin/structure/register/specializations', form: { code: `SP${suffix}`, name: 'orphan specialization' }, label: 'specialization without department', expect: [422] },
        { flow: 'register-badparent', method: 'POST', path: '/admin/structure/register/specializations', form: { code: `SP${suffix}`, name: 'ghost department', department_id: randomUUID() }, label: 'specialization with unknown department', expect: [422] },
        { flow: 'register-oversize', method: 'POST', path: '/admin/structure/register/shared-programmes', form: { code: `OV${suffix}`, name: 'n'.repeat(400) }, label: 'programme name over 191', expect: [422] },
    ];
    for (const probe of cases) {
        const outcome = await send(page, probe);
        verdict(probe, outcome, 'structure-desktop');
        expect(outcome.status, `${probe.flow} (${probe.label}) -> ${outcome.status} body=${outcome.body}`).toBe(probe.expect[0]);
    }
    expect(count('select count(*) as total from academic_programmes where code = ?', `OV${suffix}`)).toBe(0);
    expect(count('select count(*) as total from specializations where code = ?', `SP${suffix}`)).toBe(0);
});
