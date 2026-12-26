import { examDatabase, questions } from './exam-fixture';
import { loginOffice } from './officer-login';
import { expect, test, type Locator, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';

// The officer sign-in can wait for the next authenticator step, which outlasts the default test budget.
test.describe.configure({ timeout: 150_000 });

/** The authored question text, which every kind carries and no kind types into an input. */
function questionEditor(dialog: Locator): Locator {
    return dialog.getByRole('textbox', { name: 'Question', exact: true });
}

/**
 * Writes the question through its rich-text editor.
 *
 * The field is a TipTap surface rather than a textarea, so the caret has to be placed by a click and the
 * words typed into it. Selecting first lets a revision replace the text the record already holds.
 */
async function writeQuestion(page: Page, editor: Locator, text: string): Promise<void> {
    await editor.click();
    await page.keyboard.press('Control+A');
    await page.keyboard.type(text);
    await expect(editor).toContainText(text);
}

function optionRow(dialog: Locator, value: string): Locator {
    return dialog.getByRole('listitem').filter({ hasText: value });
}

/** Commits one option through its own add action, which must never submit the form. */
async function addOption(dialog: Locator, value: string): Promise<void> {
    await dialog.getByLabel('New option').fill(value);
    await dialog.getByRole('button', { name: 'Add an option' }).click();
    await expect(optionRow(dialog, value)).toBeVisible();
}

/** Nothing on the rebuilt form is a textarea and the word "Prompt" is retired from the whole surface. */
async function expectQuestionWording(dialog: Locator): Promise<void> {
    await expect(dialog.locator('textarea')).toHaveCount(0);
    await expect(dialog.getByText(/Prompt/)).toHaveCount(0);
}

test('the officer opens a bank with an authored question and saves a revision', async ({ page }, info) => {
    await loginOffice(page);
    await page.goto('/admin/cbt');
    await expect(page.getByRole('heading', { name: 'CBT examinations', exact: true, level: 1 })).toBeVisible();

    const topic = `Officer focus controls ${info.project.name}`;
    await page.getByRole('button', { name: 'New bank' }).click();
    const dialog = page.getByRole('dialog');

    // Course is a server-backed lookup: the code is typed and the row the lookup returns is chosen.
    await dialog.getByLabel('Course').fill('DEMO-CSC101');
    // Lookup results portal to document.body, so they are outside the dialog subtree.
    await page.getByRole('option', { name: /DEMO-CSC101/ }).click();

    // The topic appears with the course and stays the only place a bank is ever named.
    await dialog.getByLabel('Bank topic').fill(topic);
    await dialog.getByLabel('Question type').selectOption({ label: 'Multiple choice' });
    await expect(dialog.getByText('The candidate picks one answer from your list.')).toBeVisible();
    await writeQuestion(page, questionEditor(dialog), 'Which control detects a focus change?');
    await addOption(dialog, 'Screen guard');
    await addOption(dialog, 'Firewall');
    await expect(optionRow(dialog, 'Screen guard').getByRole('button', { name: 'Remove Screen guard' })).toBeVisible();
    // The accepted answer is picked from the options the author added, so it cannot be spelled wrong.
    // The exact name keeps the select apart from the per-option ticks, which read "…as the correct answer".
    await dialog.getByRole('combobox', { name: 'Correct answer', exact: true })
        .selectOption({ label: 'Screen guard' });
    await expect(questionEditor(dialog)).toContainText('Which control detects a focus change?');
    await expectQuestionWording(dialog);
    await dialog.getByRole('button', { name: 'Create bank and question' }).click();
    // The drawer closes only on a saved bank, so its absence is the readback that the options posted.
    await expect(dialog).toHaveCount(0);

    const bank = page.getByRole('row').filter({ hasText: topic });
    await expect(bank).toHaveCount(1);
    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog.getByRole('columnheader', { name: 'Question' })).toBeVisible();
    await expect(dialog).toContainText('Which control detects a focus change?');
    await expectQuestionWording(dialog);

    await dialog.getByRole('button', { name: 'Revise' }).click();
    await expect(dialog.getByText('Which control detects a focus change?')).toBeVisible();
    await writeQuestion(page, questionEditor(dialog), 'Which control records a focus change?');
    await dialog.getByRole('button', { name: 'Save revision' }).click();
    await expect(dialog).toHaveCount(0);

    await page.reload();
    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog).toContainText('Which control records a focus change?');
    await expect(dialog.getByRole('cell', { name: '2', exact: true })).toBeVisible();
});

test('the officer adds a written question to an open bank and revises it', async ({ page }, info) => {
    const topic = `Revised focus notes ${info.project.name}`;
    const db = examDatabase();
    db.prepare("INSERT INTO question_banks (id,course_id,topic) SELECT ?,id,? FROM courses WHERE code='DEMO-CSC101'")
        .run(randomUUID(), topic);
    db.close();

    await loginOffice(page);
    await page.goto('/admin/cbt');
    const bank = page.getByRole('row').filter({ hasText: topic });
    await expect(bank).toHaveCount(1);
    await bank.getByRole('button', { name: 'Open bank' }).click();

    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Add question', exact: true }).click();

    // A bank already holds its name, so the editor states it as context instead of offering a topic field.
    // The course line only the context strip carries names the bank the question is filed in.
    await expect(dialog.getByText('Question bank')).toBeVisible();
    await expect(dialog.getByText('DEMO-CSC101 · Introduction to Computing')).toBeVisible();
    await expect(dialog.getByRole('textbox', { name: 'Bank topic' })).toHaveCount(0);

    await dialog.getByLabel('Question type').selectOption({ label: 'Essay' });
    await writeQuestion(page, questionEditor(dialog), 'Explain how a focus change is handled.');
    await expect(dialog.getByText('A person marks it against your guide.')).toBeVisible();
    await dialog.getByRole('textbox', { name: 'Marking guide' }).click();
    await page.keyboard.type('Two marks for the event, one for the handler.');
    // Key points are the prose kind's own chip list, and they are posted with the record.
    await dialog.getByRole('textbox', { name: 'Key points (optional)' }).fill('focusout');
    await dialog.getByRole('button', { name: 'Add a key point' }).click();
    await expect(dialog.getByRole('list', { name: 'Key points (optional)' }).getByRole('listitem'))
        .toContainText('focusout');
    await dialog.getByRole('button', { name: 'Add question', exact: true }).click();
    await expect(dialog).toHaveCount(0);

    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog).toContainText('Explain how a focus change is handled.');
    await expectQuestionWording(dialog);
    await dialog.getByRole('button', { name: 'Revise' }).click();
    await expect(dialog.getByText('Revision 1')).toBeVisible();
    await expect(dialog.getByText('Saving writes revision 2.')).toBeVisible();
    await writeQuestion(page, questionEditor(dialog), 'Explain how a focus change is recorded.');
    await dialog.getByRole('button', { name: 'Save revision' }).click();
    await expect(dialog).toHaveCount(0);

    await page.reload();
    await bank.getByRole('button', { name: 'Open bank' }).click();
    await expect(dialog).toContainText('Explain how a focus change is recorded.');
    await expect(dialog.getByRole('cell', { name: '2', exact: true })).toBeVisible();
});

test('the officer schedules a sitting once the blueprint balances', async ({ page }, info) => {
    const db = examDatabase();
    const bankTopic = `Drawn prompts ${info.project.name}`;
    questions(db, bankTopic);
    const item = randomUUID();
    const title = `Officer mid-term ${info.project.name}`;
    db.prepare(`INSERT INTO assessment_items (id,gradebook_id,title,kind,weight_percent,maximum_score,created_at,updated_at)
        SELECT ?,g.id,?,'exam',0,2,datetime('now'),datetime('now') FROM gradebooks g
        JOIN offerings o ON o.id=g.offering_id WHERE o.external_offering_id='DEMO-CSC101-2026-1'`).run(item, title);
    try {
        await loginOffice(page);
        await page.goto('/admin/cbt');
        await page.getByRole('button', { name: /Examinations/ }).click();
        await page.getByRole('button', { name: 'Schedule examination' }).click();
        const dialog = page.getByRole('dialog');
        const create = dialog.getByRole('button', { name: 'Create examination' });
        await expect(create).toBeDisabled();

        // The drawer only reveals the item step of a course whose offering has been chosen.
        const course = dialog.getByLabel('Course offering');
        await course.fill('DEMO-CSC101');
        await page.getByRole('option').filter({ hasText: 'DEMO-CSC101' }).first().click();
        await expect(dialog.getByText('Choose the course offering first.')).toHaveCount(0);

        await dialog.getByLabel('Assessment item').selectOption({ value: item });

        // A bank is chosen from the picker, then its questions are ticked inside that bank's own dialog.
        await dialog.getByRole('combobox', { name: 'Banks to choose questions from' }).fill(bankTopic);
        await page.getByRole('option').filter({ hasText: bankTopic }).first().click();

        const bankRow = dialog.getByRole('group', { name: 'The paper' })
            .getByRole('listitem').filter({ hasText: bankTopic });
        await bankRow.getByRole('button', { name: 'Choose questions' }).click();

        const picker = page.getByRole('dialog')
            .filter({ hasText: 'Tick the questions this paper takes from the bank' });
        const first = picker.getByRole('listitem').filter({ hasText: 'First prompt' });
        await first.getByRole('checkbox').click();
        await expect(first.getByRole('checkbox')).toHaveAttribute('aria-checked', 'true');
        await first.getByLabel('Marks this question carries').fill('2');
        await expect(picker.getByText('1 of 2 ticked from this bank')).toBeVisible();
        await picker.getByRole('button', { name: 'Done' }).click();

        await expect(dialog.getByText('2 of 2 marks assigned')).toBeVisible();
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
        // The desk names the paper it froze; the attempt count sits behind its own disclosure.
        await expect(dialog.getByText(`Questions in ${bankTopic} can no longer be added to`)).toBeVisible();
        await expect(dialog.getByText('As built')).toBeVisible();
        await expect(dialog.getByText('Manual approval')).toBeVisible();
        await expect(dialog).toContainText('No candidate has started this sitting.');
    } finally {
        db.close();
    }
});
