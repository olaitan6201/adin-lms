import { examDatabase } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test, type Page } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';

// The officer sign-in can wait for the next authenticator step, which outlasts the default test budget.
test.describe.configure({ timeout: 90_000 });

const offering = 'DEMO-CSC101-2026-1';

type SheetFixture = { item: string; score: string; learner: string; matric: string; title: string };

/** The institutional A–F scale the demo campus grades against, highest band first. */
const institutionalScale: [string, number, number][] = [
    ['A', 70, 5],
    ['B', 60, 4],
    ['C', 50, 3],
    ['D', 45, 2],
    ['E', 40, 1],
    ['F', 0, 0],
];

/**
 * The run database seeds no admission sets, so the demo policy is pinned without any scale rows and the
 * panel has nothing to read. The spec writes the bands it checks and removes them afterwards.
 */
function seedScale(db: ReturnType<typeof examDatabase>): string[] {
    const policy = db.prepare(`SELECT g.policy_id AS id FROM gradebooks g
        JOIN offerings o ON o.id = g.offering_id WHERE o.external_offering_id = ?`).get(offering) as { id: string };
    db.prepare(`DELETE FROM grade_boundaries WHERE policy_id = ? AND entry_cohort_id IS NULL
        AND grade IN ('A','B','C','D','E','F')`).run(policy.id);

    return institutionalScale.map(([grade, minimum, points]) => {
        const id = randomUUID();
        db.prepare(`INSERT INTO grade_boundaries (id, policy_id, entry_cohort_id, minimum_percent, grade, points, created_at, updated_at)
            VALUES (?, ?, NULL, ?, ?, ?, datetime('now'), datetime('now'))`).run(id, policy.id, minimum, grade, points);

        return id;
    });
}

function dropScale(db: ReturnType<typeof examDatabase>, rows: string[]) {
    for (const id of rows) {
        db.prepare('DELETE FROM grade_boundaries WHERE id = ?').run(id);
    }
}

/**
 * Marks one learner of the seeded offering with a record this spec owns and removes afterwards.
 */
function seedMark(db: ReturnType<typeof examDatabase>, project: string): SheetFixture {
    const item = randomUUID();
    const score = randomUUID();
    const title = `Officer sheet ${project}`;
    const book = db.prepare(`SELECT g.id, o.id AS offering FROM gradebooks g
        JOIN offerings o ON o.id = g.offering_id WHERE o.external_offering_id = ?`).get(offering) as {
        id: string; offering: string;
    };
    const learner = db.prepare(`SELECT e.id, s.matric_number AS matric FROM enrolments e
        JOIN students s ON s.id = e.student_id JOIN users u ON u.id = s.user_id
        WHERE e.offering_id = ? AND e.status = 'registered' AND u.full_name IS NOT NULL
        ORDER BY e.id LIMIT 1`).get(book.offering) as { id: string; matric: string };
    const officer = db.prepare('SELECT id FROM users WHERE email = ?')
        .get(`exam-office-${project}@demo.example.test`) as { id: string };
    // The run database is shared by every spec in the shard, so a mark left by an aborted run is replaced
    // rather than duplicated underneath this one.
    db.prepare('DELETE FROM assessment_scores WHERE item_id IN (SELECT id FROM assessment_items WHERE gradebook_id = ? AND title = ?)')
        .run(book.id, title);
    db.prepare('DELETE FROM assessment_items WHERE gradebook_id = ? AND title = ?').run(book.id, title);
    db.prepare(`INSERT INTO assessment_items (id, gradebook_id, title, kind, weight_percent, maximum_score, created_at, updated_at)
        VALUES (?, ?, ?, 'manual', 100, 10, datetime('now'), datetime('now'))`).run(item, book.id, title);
    db.prepare(`INSERT INTO assessment_scores (id, item_id, enrolment_id, revision, points, changed_by, changed_at, reason)
        VALUES (?, ?, ?, 1, 8, ?, datetime('now'), 'Marked against the guide')`).run(score, item, learner.id, officer.id);

    return { item, score, learner: learner.id, matric: learner.matric, title };
}

function dropMark(db: ReturnType<typeof examDatabase>, fixture: SheetFixture) {
    db.prepare('DELETE FROM assessment_scores WHERE id = ?').run(fixture.score);
    db.prepare('DELETE FROM assessment_items WHERE id = ?').run(fixture.item);
}

async function openSheet(page: Page, reference: string) {
    await page.goto('/admin/gradebook');
    await expect(page.getByRole('heading', { name: 'Gradebook', exact: true, level: 1 })).toBeVisible();
    await page.getByLabel('Find a course').fill('DEMO-CSC101');
    // Lookup results portal to document.body, so they are outside the field subtree.
    await page.getByRole('option', { name: new RegExp(reference) }).click();
    await expect(page.getByText(`reference ${reference}`)).toBeVisible();
}

test('the officer reads a recorded mark and filters the standing', async ({ page }, info) => {
    const db = examDatabase();
    const mark = seedMark(db, info.project.name);
    try {
        await loginOffice(page);
        await openSheet(page, offering);
        const row = page.getByRole('row').filter({ hasText: mark.matric });
        await expect(row).toContainText('Not computed');
        await expect(row.getByRole('cell', { name: '8', exact: true })).toBeVisible();
        await expect(row.getByRole('button', { name: 'Moderation' })).toHaveCount(0);

        await page.getByLabel('State').selectOption('published');
        await expect(page.getByText('No student matches this filter.')).toBeVisible();
        await page.getByLabel('State').selectOption('');
        await expect(row).toBeVisible();
    } finally {
        dropMark(db, mark);
        db.close();
    }
});

test('the officer reads the policy, the history and downloads the sheet', async ({ page }, info) => {
    const db = examDatabase();
    const mark = seedMark(db, info.project.name);
    const bands = seedScale(db);
    try {
        await loginOffice(page);
        await openSheet(page, offering);
        await page.getByRole('button', { name: 'Weights and rubric' }).click();
        await expect(page.getByRole('heading', { name: 'Assessment weights and grading policy' })).toBeVisible();
        await expect(page.getByRole('cell', { name: mark.title, exact: true })).toBeVisible();
        await expect(page.getByText('from 70% upwards')).toBeVisible();
        await expect(page.getByText('from 0% upwards')).toBeVisible();

        await page.getByRole('button', { name: 'History', exact: true }).click();
        const change = page.getByRole('row').filter({ hasText: mark.matric });
        await expect(change).toContainText('new → 8');
        await expect(change).toContainText('Marked against the guide');

        await page.getByRole('button', { name: 'Score sheet' }).click();
        const downloaded = page.waitForEvent('download');
        await page.getByRole('button', { name: 'Download sheet' }).click();
        const file = await downloaded;
        expect(file.suggestedFilename()).toBe('demo-csc101-gradebook.csv');
        const path = info.outputPath(file.suggestedFilename());
        await file.saveAs(path);
        const csv = await readFile(path, 'utf8');
        const cells = (line: string) => line.match(/"[^"]*"/g)?.map((cell) => cell.slice(1, -1)) ?? [];
        const headings = cells(csv.split('\r\n')[0]);
        const learnerLine = csv.split('\r\n').find((line) => line.includes(mark.matric)) ?? '';
        const learnerCells = cells(learnerLine);
        expect(headings).toContain(`${mark.title} /10`);
        expect(learnerCells[headings.indexOf(`${mark.title} /10`)]).toBe('8');
        expect(learnerCells.at(-1)).toBe('Not computed');
    } finally {
        dropScale(db, bands);
        dropMark(db, mark);
        db.close();
    }
});
