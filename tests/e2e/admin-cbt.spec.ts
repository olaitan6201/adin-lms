import { examDatabase, questions } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';

// The officer sign-in can wait for the next authenticator step, which outlasts the default test budget.
test.describe.configure({ timeout: 90_000 });

test('the officer authors a question into the course bank and revises it', async ({ page }, info) => {
    await loginOffice(page);
    await page.goto('/admin/cbt');
    await expect(page.getByRole('heading', { name: 'CBT examinations', exact: true, level: 1 })).toBeVisible();

    const topic = `Officer prompts ${info.project.name}`;
    await page.getByRole('button', { name: 'New question' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Course').fill('DEMO-CSC101');
    // Lookup results portal to document.body, so they are outside the dialog subtree.
    await page.getByRole('option', { name: /DEMO-CSC101/ }).click();
    await dialog.getByLabel('Bank topic').fill(topic);
    await dialog.getByLabel(/Prompt/).fill('Which control detects a focus change?');
    await dialog.getByLabel('Choices (one per line)').fill('Screen guard\nFirewall');
    await dialog.getByLabel(/Accepted answer/).fill('Screen guard');
    await dialog.getByRole('button', { name: 'Add question' }).click();
    await expect(dialog).toHaveCount(0);

    const bank = page.getByRole('row').filter({ hasText: topic });
    await expect(bank).toHaveCount(1);
    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog).toContainText('Which control detects a focus change?');

    await dialog.getByRole('button', { name: 'Revise' }).click();
    await dialog.getByLabel(/Prompt/).fill('Which control records a focus change?');
    await dialog.getByRole('button', { name: 'Save revision' }).click();
    await expect(dialog).toHaveCount(0);

    await page.reload();
    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog).toContainText('Which control records a focus change?');
    await expect(dialog.getByRole('cell', { name: '2', exact: true })).toBeVisible();
});

test('the officer schedules a sitting once the blueprint balances', async ({ page }, info) => {
    const db = examDatabase();
    const bankTopic = `Drawn prompts ${info.project.name}`;
    questions(db, bankTopic);
    const item = randomUUID();
    const title = `Officer mid-term ${info.project.name}`;
    db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score)
        SELECT ?,g.id,?,'exam',0,2 FROM gradebooks g
        JOIN offerings o ON o.id=g.offering_id WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(item, title);
    try {
        await loginOffice(page);
        await page.goto('/admin/cbt');
        await page.getByRole('button', { name: /Examinations/ }).click();
        await page.getByRole('button', { name: 'Schedule examination' }).click();
        const dialog = page.getByRole('dialog');
        const create = dialog.getByRole('button', { name: 'Create examination' });
        await expect(create).toBeDisabled();

        await dialog.getByLabel('Assessment item').fill(title);
        await page.getByRole('option', { name: title }).click();
        const slot = dialog.getByRole('article')
            .filter({ hasText: bankTopic })
            .filter({ hasText: 'First prompt' });
        await slot.getByRole('checkbox').click();
        await expect(slot.getByRole('checkbox')).toHaveAttribute('aria-checked', 'true');
        await slot.getByLabel('Possible points').fill('2');
        await expect(dialog.getByText('Selected total: 2 / 2 points')).toBeVisible();
        await expect(create).toBeEnabled();
        await create.click();
        await expect(dialog).toHaveCount(0);

        const exam = page.getByRole('row').filter({ hasText: title });
        await expect(exam).toHaveCount(1);
        expect(db.prepare('SELECT count(*) AS total FROM examinations WHERE item_id=?').get(item))
            .toEqual({ total: 1 });
        expect(db.prepare(`SELECT count(*) AS total FROM audit_logs a
            JOIN examinations e ON 'examinations:'||e.id=a.subject_key
            WHERE a.action='examination.scheduled' AND e.item_id=?`).get(item)).toEqual({ total: 1 });

        await exam.getByRole('button', { name: 'Blueprint' }).click();
        await expect(dialog).toContainText('Fixed question');
        await expect(dialog).toContainText('Manual approval');
        await expect(dialog).toContainText('No candidate has started this sitting.');
    } finally {
        db.close();
    }
});