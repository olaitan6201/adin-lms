import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';

async function signIn(page: Page, login: string) {
    await page.goto('/login');
    await page.getByLabel('Email, matric number or staff ID').fill(`${login}@demo.example.test`);
    await page.getByRole('textbox', { name: 'Password', exact: true }).fill('password');
    await page.getByRole('button', { name: /sign in/i }).press('Enter');
    if (login.startsWith('privacy-')) {
        const factor = join(process.env.PORTAL_E2E_RUN!, `${login}.factor`);
        const otp = execFileSync('php', ['-r', 'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(file_get_contents($argv[1]));', factor], { encoding: 'utf8' });
        await page.getByLabel('Authenticator code').fill(otp);
        await page.getByRole('button', { name: /verify code/i }).press('Enter');
    }
    await expect(page).toHaveURL(login.startsWith('privacy-') ? /\/admin\/overview$/ : /\/dashboard$/, { timeout: 20_000 });
}

test('guardian can switch between two approved records using the displayed references', async ({ page }, info) => {
    await signIn(page, `guardian-${info.project.name}`);
    await page.goto('/guardian');
    const records = page.getByRole('link', { name: /View progress ·/ });
    await expect(records).toHaveCount(2);
    const references = (await records.allTextContents()).map(text => text.match(/· ([a-f0-9]{8})/)![1]);
    expect(references[0]).not.toBe(references[1]);
    await records.first().focus();
    for (const [index, reference] of references.entries()) {
        if (index > 0) {
            await expect(records.first()).toBeFocused();
            await page.keyboard.press('Tab');
        }
        await expect(records.nth(index)).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(page.getByRole('heading', { name: `Shared progress · ${reference}` })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Completed lessons' })).toBeVisible();
        await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.getByRole('link', { name: 'Back to approved records' })).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(records).toHaveCount(2);
    }
});

test('privacy case corrections choose references instead of typing identifiers', async ({ page, browser }, info) => {
    test.setTimeout(120_000);
    const account = `guardian-${info.project.name}@demo.example.test`;
    const caseNumber = `CASE-${info.project.name}`;
    await signIn(page, `privacy-${info.project.name}`);
    await page.goto('/operations/privacy');
    await expect(page.getByLabel(/UUID/i)).toHaveCount(0);

    const opening = page.locator('#open-case');
    const reference = opening.getByLabel('External case reference');
    const subject = opening.getByLabel('Affected account');
    const submit = opening.getByRole('button', { name: 'Open case', exact: true });
    await reference.fill(caseNumber);
    await reference.press('Tab');
    await expect(subject).toBeFocused();
    await subject.fill('not-an-account');
    await expect(page.getByText('No matching records.')).toBeVisible();
    await subject.press('Tab');
    await expect(submit).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(subject).toBeFocused();
    await expect(subject).toHaveAccessibleDescription(/choose the affected account from the search results/i);
    await expect(reference).toHaveValue(caseNumber);
    await expect(page.getByText('Case opened.')).toHaveCount(0);
    await page.screenshot({ path: info.outputPath('case-correction.png') });
    await opening.getByLabel('Case type').selectOption('breach');
    await subject.fill('');
    await reference.fill('bad reference!');
    await submit.press('Enter');
    await expect(reference).toBeFocused();
    await expect(reference).toHaveAccessibleDescription(/letters, numbers/i);
    await expect(opening.getByLabel('Case type')).toHaveValue('breach');
    await reference.fill(caseNumber);
    await submit.press('Enter');
    await expect(page.getByText('Case opened.')).toBeVisible();
    await expect(page.getByRole('heading', { name: `${caseNumber} · breach` })).toBeVisible();

    const approve = page.getByRole('region', { name: 'Approve a case action' });
    const approvedAccount = approve.getByLabel('Affected account');
    const approveButton = approve.getByRole('button', { name: 'Create approval receipt' });
    await approvedAccount.fill('00000000-0000-4000-8000-000000000001');
    await expect(page.getByText('No matching records.')).toBeVisible();
    await approve.getByLabel('Case reference').fill(caseNumber);
    await approveButton.press('Enter');
    await expect(approve.getByRole('alert')).toHaveText('Choose the account and the approval receipt before submitting.');
    await expect(approve.getByRole('status')).toHaveCount(0);
    await approvedAccount.fill(`guardian-${info.project.name}`);
    await page.getByRole('option').filter({ hasText: account }).first().click();
    await expect(approve.locator('input[type="hidden"][name="subject"]')).not.toHaveValue('');
    await approveButton.press('Enter');
    await expect(approve.getByRole('status')).toHaveText(new RegExp(`^Approval recorded for ${caseNumber}\\.`));

    const executor = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: page.viewportSize()! });
    try {
        await signIn(executor, `privacy-executor-${info.project.name}`);
        await executor.goto('/operations/privacy');
        const execute = executor.getByRole('region', { name: 'Execute an approval' });
        const executeButton = execute.getByRole('button', { name: 'Execute recorded action' });
        // Substring label matching would also answer to "Case reference on the approval receipt", and the
        // picker label carries an aria-hidden required mark, so pin the exact accessible name of the control.
        const receipt = execute.getByRole('combobox', { name: 'Approval receipt', exact: true });
        const receiptReference = execute.getByLabel('Case reference on the approval receipt');
        await expect(receipt).toHaveCount(0);
        await execute.getByLabel('Affected account').fill(`guardian-${info.project.name}`);
        await executor.getByRole('option').filter({ hasText: account }).first().click();
        await expect(receipt).toBeVisible();
        await receipt.fill(caseNumber);
        await executor.getByRole('option').filter({ hasText: caseNumber }).first().click();
        await receiptReference.fill('DIFFERENT-CASE');
        await execute.getByRole('checkbox').check();
        await executeButton.press('Enter');
        await expect(receiptReference).toBeFocused();
        await expect(receiptReference).toHaveAccessibleDescription(/case reference recorded on this approval/i);
        await expect(execute.getByRole('status')).toHaveCount(0);
        await receiptReference.fill(caseNumber);
        await execute.getByRole('checkbox').check();
        await executeButton.press('Enter');
        await expect(execute.getByRole('status')).toHaveText('Approved action completed.');
        await expect(execute.locator('pre')).toContainText(account);
    } finally {
        await executor.close();
    }
    await page.getByLabel('Incident reference').fill(`INC-${info.project.name}`);
    await page.getByRole('button', { name: 'Record referral' }).press('Enter');
    await expect(page.getByText('Referral recorded.')).toBeVisible();
    await page.goto('/operations');
    const retention = page.getByLabel('Retention period (days)');
    await retention.fill('0');
    await page.getByRole('button', { name: 'Save retention period' }).press('Enter');
    await expect(retention).toBeFocused();
    await expect(page.getByText('Retention period saved.')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});
