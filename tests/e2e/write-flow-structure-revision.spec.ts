import { AUDIT_CORRECTED, auditRows, dbAll, one } from './write-flow-db';
import { assertProbe, record, send, verdict, type Probe } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';
import { createHash, randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 240_000 });

/** Mirrors StructureRegister::revision(): sha256 of "<table>:<key>:<revision_number>". */
function revisionToken(id: string, revisionNumber: number): string {
    return createHash('sha256').update(`academic_programmes:${id}:${String(revisionNumber)}`).digest('hex');
}

function patchProbe(flow: string, label: string, id: string, code: string, name: string, revision: string): Probe {
    return {
        flow, method: 'PATCH', label, expect: [422],
        path: `/admin/structure/register/shared-programmes/${id}`,
        form: { code, name, revision },
    };
}

/** Creates a programme this run owns and returns the record the revision token is derived from. */
async function createdProgramme(page: Page, suffix: string) {
    await assertProbe(page, {
        flow: 'register-programme', method: 'POST', path: '/admin/structure/register/shared-programmes',
        form: { code: `REV${suffix}`, name: `E2E revision programme ${suffix}` },
        label: 'create programme for revision probes', expect: [302],
    }, 'structure-desktop');
    const rows = dbAll('select id, revision_number from academic_programmes where code = ?', `REV${suffix}`);
    expect(rows, 'the created programme must be readable for revision probes').toHaveLength(1);

    return { id: String(rows[0].id), revision: Number(rows[0].revision_number), code: `REV${suffix}` };
}

test('structure register: a fabricated revision token must not rewrite the row', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 8).toUpperCase();
    const programme = await createdProgramme(page, suffix);
    const stale = patchProbe('register-stale', 'patch with a fabricated revision token',
        programme.id, programme.code, `Tampered ${suffix}`, 'f'.repeat(64));
    await assertProbe(page, stale, 'structure-desktop');

    const name = one('select name from academic_programmes where id = ?', programme.id);
    record(`register-stale | name after stale patch | ${name}`);
    expect(name, 'a fabricated revision must not rewrite the row').toBe(`E2E revision programme ${suffix}`);
});

test('structure register: a missing revision token is refused', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 8).toUpperCase();
    const programme = await createdProgramme(page, suffix);
    const absent: Probe = {
        flow: 'register-no-token', method: 'PATCH', label: 'patch without a revision token', expect: [422],
        path: `/admin/structure/register/shared-programmes/${programme.id}`,
        form: { code: programme.code, name: `Untracked ${suffix}` },
    };
    await assertProbe(page, absent, 'structure-desktop');
    expect(one('select name from academic_programmes where id = ?', programme.id)).toBe(`E2E revision programme ${suffix}`);
});

test('structure register: the live revision token renames once and then cannot be replayed', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 8).toUpperCase();
    const programme = await createdProgramme(page, suffix);
    const live = revisionToken(programme.id, programme.revision);

    const correct = patchProbe('register-live-revision', 'patch with the current revision token',
        programme.id, programme.code, `Renamed ${suffix}`, live);
    correct.expect = [302];
    await assertProbe(page, correct, 'structure-desktop');

    const after = dbAll('select name, revision_number from academic_programmes where id = ?', programme.id)[0];
    const actions = auditRows(`academic_programmes:${programme.id}`).map((row) => String(row.action));
    record(`register-live-revision | after correct | ${JSON.stringify(after)} | audit ${JSON.stringify(actions)}`);
    expect(String(after.name)).toBe(`Renamed ${suffix}`);
    expect(Number(after.revision_number)).toBe(programme.revision + 1);
    expect(actions, 'a register correction must be audited').toContain(AUDIT_CORRECTED);

    const replay = patchProbe('register-replay-token', 'reuse a consumed revision token',
        programme.id, programme.code, `Replayed ${suffix}`, live);
    const replayOutcome = await send(page, replay);
    expect(verdict(replay, replayOutcome, 'structure-desktop'), `replay -> ${replayOutcome.status} ${replayOutcome.body}`).toBeTruthy();
    expect(one('select name from academic_programmes where id = ?', programme.id), 'a consumed token must not apply')
        .toBe(`Renamed ${suffix}`);
});
