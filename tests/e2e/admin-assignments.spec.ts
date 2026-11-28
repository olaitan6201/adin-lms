import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';

async function loginOffice(page: Page) {
    const otp = execFileSync('php', ['-r',
        'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(file_get_contents($argv[1]));',
        join(process.env.PORTAL_E2E_RUN!, 'exam-office.factor')], { encoding: 'utf8' });
    await page.goto('/login');
    await page.locator('[name=email]').fill('exam-office@demo.example.test');
    await page.locator('[name=password]').fill('password');
    await page.getByRole('button', { name: /sign in/i }).click();
    await page.getByLabel('Authenticator code').fill(otp);
    await page.getByRole('button', { name: /verify code/i }).click();
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

test('the officer edits an assignment and it persists', async ({ page }, info) => {
    await loginOffice(page);
    await page.goto('/admin/assignments');
    await expect(page.getByRole('heading', { name: 'Assignments', exact: true, level: 1 })).toBeVisible();

    const title = `Reviewed reflection ${info.project.name}`;
    const row = page.getByRole('row').filter({ hasText: /^Computing reflection/ }).first();
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Title').fill(title);
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toHaveCount(0);

    await page.getByRole('button', { name: /Marking queue/ }).click();
    await expect(page.getByText('No submissions for this assignment.')).toBeVisible();

    await page.reload();
    await expect(page.getByText(title, { exact: true })).toBeVisible();
});