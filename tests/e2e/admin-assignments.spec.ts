import { examDatabase } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

// The officer sign-in can wait for the next authenticator step, which outlasts the default test budget.
test.describe.configure({ timeout: 90_000 });

test('the officer edits an assignment and it persists', async ({ page }, info) => {
    const db = examDatabase();
    const item = randomUUID();
    const assignment = randomUUID();
    const title = `Officer draft ${info.project.name}`;
    try {
        // A record this test owns keeps the seeded assignment title available to the other assessment specs.
        db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score)
            SELECT ?,g.id,?,'assignment',0,20 FROM gradebooks g
            JOIN offerings o ON o.id=g.offering_id WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(item, title);
        db.prepare(`INSERT INTO assignments (id,item_id,instructions,opens_at,due_at,closes_at,accepted_formats,max_bytes,late_policy,editable,group_work)
            VALUES (?,?,?,datetime('now','-1 hour'),datetime('now','+3 day'),datetime('now','+4 day'),'["pdf","docx"]',5242880,'{"allow":false}',0,0)`)
            .run(assignment, item, 'Draft brief owned by the officer desk spec.');
        await loginOffice(page);
        await page.goto('/admin/assignments');
        await expect(page.getByRole('heading', { name: 'Assignments', exact: true, level: 1 })).toBeVisible();

        const row = page.getByRole('row').filter({ hasText: title });
        await expect(row).toHaveCount(1);
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        const dialog = page.getByRole('dialog');
        const revised = `Reviewed draft ${info.project.name}`;
        await dialog.getByLabel('Title').fill(revised);
        await dialog.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(dialog).toHaveCount(0);

        await page.getByRole('button', { name: /Marking queue/ }).click();
        await expect(page.getByText('No submissions for this assignment.')).toBeVisible();

        await page.reload();
        await expect(page.getByText(revised, { exact: true })).toBeVisible();
    } finally {
        db.close();
    }
});
