import { AUDIT_IMPORTED, count, dbAll } from './write-flow-db';
import { record, send, upload, verdict, type Probe, type Upload } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 240_000 });

const mapping = { 'columns[kind]': 0, 'columns[code]': 1, 'columns[name]': 2, 'columns[parent_code]': 3 };

type PreviewRow = { code: string; existing: boolean; kind: string; line: number; name: string; parent: string };

type Preview = { rows?: PreviewRow[]; created?: number; errors?: Record<string, string>; confirmation?: string | null };

function csvFile(suffix: string, text: string): Upload {
    return { name: `structure-${suffix}.csv`, mimeType: 'text/csv', buffer: Buffer.from(text) };
}

test('structure CSV import: columns, preview, store, then replay proves idempotency', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const suffix = randomUUID().slice(0, 6).toUpperCase();
    const csv = [
        'kind,code,name,parent_code',
        `faculty,FAC${suffix},E2E Imported Faculty,`,
        `department,DEP${suffix},E2E Imported Department,FAC${suffix}`,
        `programme,PRG${suffix},E2E Imported Programme,DEP${suffix}`,
    ].join('\n');
    const file = csvFile(suffix, csv);

    const columns = await upload(page, '/admin/structure/import/columns', {}, file);
    record(`import-columns | status=${columns.status} body=${columns.body.slice(0, 200)}`);
    expect(columns.status).toBe(200);

    const preview = await upload(page, '/admin/structure/import/preview', mapping, file);
    record(`import-preview | status=${preview.status} body=${preview.body.slice(0, 400)}`);
    expect(preview.status).toBe(200);
    const parsed = JSON.parse(preview.body) as Preview;
    expect(parsed.rows ?? [], 'preview must plan three units').toHaveLength(3);
    expect(parsed.created).toBe(3);
    const confirmation = parsed.confirmation ?? '';
    expect(confirmation.length, 'preview must hand back a 64-character confirmation').toBe(64);

    const committed = await upload(page, '/admin/structure/import', { ...mapping, confirmation }, file);
    record(`import-store | status=${committed.status} body=${committed.body.slice(0, 300)}`);
    expect(committed.status).toBe(200);
    expect((JSON.parse(committed.body) as { created: number }).created).toBe(3);
    expect(count('select count(*) as total from faculties where code = ?', `FAC${suffix}`)).toBe(1);
    expect(count('select count(*) as total from departments where code = ?', `DEP${suffix}`)).toBe(1);
    expect(count('select count(*) as total from programmes where code = ?', `PRG${suffix}`)).toBe(1);

    const wiring = dbAll(
        `select d.code, d.name, f.code as parent from departments d
         left join faculties f on f.id = d.faculty_id where d.code = ?`, `DEP${suffix}`);
    record(`import-store | department parent wiring | ${JSON.stringify(wiring)}`);
    expect(String(wiring[0]?.parent), 'the imported department must hang off the imported faculty').toBe(`FAC${suffix}`);
    expect(count('select count(*) as total from audit_logs where action = ?', AUDIT_IMPORTED)).toBeGreaterThanOrEqual(3);

    const replayPreview = await upload(page, '/admin/structure/import/preview', mapping, file);
    record(`import-replay-preview | status=${replayPreview.status} body=${replayPreview.body.slice(0, 300)}`);
    expect(replayPreview.status).toBe(200);
    const replayed = JSON.parse(replayPreview.body) as Preview;
    expect(replayed.created, 'a replay of an imported CSV must plan nothing new').toBe(0);
    expect(replayed.rows ?? [], 'every replayed row must still be listed').toHaveLength(3);
    expect((replayed.rows ?? []).every((row) => row.existing),
        'every replayed row must be marked as already present').toBe(true);

    const stale = await upload(page, '/admin/structure/import', { ...mapping, confirmation }, file);
    record(`import-replay-stale-token | status=${stale.status} body=${stale.body.slice(0, 250)}`);
    expect(stale.status, 'the token from the first preview no longer describes the live plan').toBe(422);
    expect(count('select count(*) as total from faculties where code = ?', `FAC${suffix}`)).toBe(1);

    const replay = await upload(page, '/admin/structure/import',
        { ...mapping, confirmation: replayed.confirmation ?? '' }, file);
    record(`import-replay | status=${replay.status} body=${replay.body.slice(0, 300)}`);
    expect(replay.status).toBe(200);
    expect((JSON.parse(replay.body) as { created: number }).created, 'replay must create nothing new').toBe(0);
    expect(count('select count(*) as total from faculties where code = ?', `FAC${suffix}`)).toBe(1);

    const tampered = await upload(page, '/admin/structure/import', { ...mapping, confirmation: replayed.confirmation ?? '' },
        csvFile(suffix, csv.replace('E2E Imported Faculty', 'Tampered Faculty')));
    record(`import-tampered | status=${tampered.status} body=${tampered.body.slice(0, 250)}`);
    expect(tampered.status, 'a different file behind the same confirmation must be refused').toBe(422);
    expect(count('select count(*) as total from faculties where name = ?', 'Tampered Faculty')).toBe(0);
});

test('structure CSV import: garbage input must fail as validation, never as a 500', async ({ page }) => {
    await loginAs(page, 'structure-desktop');
    const junk = csvFile('junk', 'only,one\n1,2\n');
    const columns = await upload(page, '/admin/structure/import/columns', {}, junk);
    record(`import-junk-columns | status=${columns.status} body=${columns.body.slice(0, 250)}`);
    expect(columns.status, 'a one-column CSV must not raise a server error').toBeLessThan(500);

    const sameColumn = await upload(page, '/admin/structure/import/preview', {
        'columns[kind]': 0, 'columns[code]': 0, 'columns[name]': 0, 'columns[parent_code]': 0,
    }, junk);
    record(`import-same-column | status=${sameColumn.status} body=${sameColumn.body.slice(0, 250)}`);
    expect(sameColumn.status).toBe(422);

    const wrongExtension = await upload(page, '/admin/structure/import/columns', {}, {
        name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('a,b,c,d'),
    });
    record(`import-wrong-extension | status=${wrongExtension.status} body=${wrongExtension.body.slice(0, 200)}`);
    expect(wrongExtension.status).toBe(422);

    const noFileProbe: Probe = {
        flow: 'import-no-file', method: 'POST', path: '/admin/structure/import/columns',
        form: {}, label: 'missing file', expect: [422],
    };
    expect(verdict(noFileProbe, await send(page, noFileProbe), 'structure-desktop')).toBeTruthy();
});
