import { expect, type Locator, type Page } from '@playwright/test';
import { join } from 'node:path';

export const brief = 'Describe the steps in your study plan and how you will review them.';
export const answer = 'Read the brief, schedule study blocks, review progress weekly.';
export const comment = 'Clear, achievable steps.';

export function deskRow(page: Page, title: string): Locator {
    return page.getByRole('row').filter({ hasText: title });
}

export async function authorAssignment(page: Page, title: string, run: string, project: string, returnScript: boolean): Promise<void> {
    await page.locator('header').getByRole('button', { name: 'New assignment' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: 'New assignment' })).toBeVisible();
    await dialog.getByLabel('Title').fill(title);
    await dialog.getByLabel('Maximum mark').fill('10');
    await dialog.getByRole('button', { name: 'Create assignment' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Awaiting settings' })).toBeVisible();
    await deskRow(page, title).getByRole('button', { name: 'Record settings' }).click();
    await expect(dialog.getByRole('heading', { name: 'Assignment settings' })).toBeVisible();
    await expect(dialog.getByRole('group', { name: 'Submission window' })).toBeVisible();
    await expect(dialog.getByLabel('Opens')).not.toHaveValue('');
    const editor = dialog.getByRole('textbox', { name: 'Instructions', exact: true });
    await editor.click();
    await page.keyboard.type(brief);
    await expect(editor).toContainText(brief);
    const formats = dialog.getByRole('combobox', { name: 'Accepted formats' });
    await formats.fill('txt');
    await formats.press('Enter');
    await expect(dialog.getByRole('button', { name: 'Remove txt' })).toBeVisible();
    await dialog.getByRole('checkbox', { name: 'Return the marked script with annotations' }).setChecked(returnScript);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: join(run, `${project}-assignment-settings.png`) });
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Awaiting settings' })).toHaveCount(0);
    await expect(deskRow(page, title).getByText('Open', { exact: true })).toBeVisible();
}

export async function submitRevision(learner: Page, url: string, run: string, project: string): Promise<void> {
    await learner.goto(url);
    await expect(learner.getByRole('region', { name: 'Assignment brief' }).getByText(brief)).toBeVisible();
    await expect(learner.getByText('One submission only.')).toBeVisible();
    await expect(learner.getByText('No submissions yet.')).toBeVisible();
    await learner.getByRole('button', { name: 'Submit revision' }).click();
    await expect(learner.getByRole('group', { name: 'Check your entries' })).toBeFocused();
    const field = learner.getByRole('textbox', { name: 'Answer', exact: true });
    await expect(field).toHaveAccessibleDescription(/required/i);
    await learner.keyboard.press('Tab');
    await expect(field).toBeFocused();
    expect(await learner.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await learner.screenshot({ path: join(run, `${project}-submission-error.png`) });
    await field.fill(answer);
    await learner.getByRole('button', { name: 'Submit revision' }).click();
    const received = learner.getByRole('region', { name: 'Submission received' });
    await expect(received.getByText('Revision received.')).toBeVisible();
    await expect(received.getByText('This assignment accepts one submission.')).toBeVisible();
    await expect(learner.getByRole('button', { name: 'Submit revision' })).toHaveCount(0);
}

export async function returnDeskMark(page: Page, learner: Page, desk: string, title: string, returnScript: boolean): Promise<void> {
    await page.goto(desk);
    // The sections strip is the first thing only this desk's identity is served, so asking for it bounds the wait
    // and names the door. Without it a page left on another person's session sits out a 403 and then waits the
    // whole test timeout for a control an error page never has.
    await expect(page.getByRole('navigation', { name: 'Page sections' })).toBeVisible({ timeout: 10_000 });
    const section = desk === '/admin/assignments' ? /Submission queue/ : /Marking queue/;
    await page.getByRole('navigation', { name: 'Page sections' }).getByRole('button', { name: section }).click();
    await expect(page.getByText('1 awaiting')).toBeVisible();
    const row = deskRow(page, title);
    await expect(row.getByText('Awaiting marking')).toBeVisible();
    await row.getByRole('button', { name: 'Open', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('heading', { name: 'Submitted work' })).toBeVisible();
    await expect(dialog.getByText(answer)).toBeVisible();
    const points = dialog.getByLabel('Points awarded');
    await points.fill('11');
    await dialog.getByRole('textbox', { name: 'Written feedback', exact: true }).fill(comment);
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog.getByRole('group', { name: 'Check your entries' })).toBeVisible();
    await expect(dialog.getByText(/exceed/)).toBeVisible();
    await points.fill('8');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await learner.reload();
    await expect(learner.getByText(comment)).toHaveCount(0);
    await expect(learner.getByText('Marked copy', { exact: true })).toHaveCount(0);
    await row.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(dialog.getByText(comment)).toBeVisible();
    const script = dialog.getByLabel('Marked copy (.pdf or .txt)');
    if (returnScript) {
        await script.setInputFiles({ name: 'marked.txt', mimeType: 'text/plain', buffer: Buffer.from('Annotated answer') });
    } else {
        await expect(script).toHaveCount(0);
    }
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await dialog.getByRole('button', { name: 'Return feedback', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await row.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(dialog.getByText('Feedback returned', { exact: true })).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Return feedback', exact: true })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Close panel' }).click();
    await learner.reload();
    await expect(learner.getByRole('heading', { name: 'Feedback', exact: true })).toBeVisible();
    await expect(learner.getByText(comment)).toBeVisible();
    await expect(learner.getByText(/Mark: 8/)).toHaveCount(0);
    if (returnScript) {
        const download = learner.waitForEvent('download');
        await learner.getByText('Marked copy', { exact: true }).click();
        expect((await download).suggestedFilename()).toBe('marked.txt');
    } else {
        await expect(learner.getByText('Marked copy', { exact: true })).toHaveCount(0);
    }
}
