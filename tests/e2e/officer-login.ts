import { expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

function currentStepAndOtp(): { step: string; code: string } {
    const output = execFileSync('php', ['-r',
        'require "vendor/autoload.php"; $totp = new PragmaRX\\Google2FA\\Google2FA;'
        + ' echo $totp->getTimestamp()." ".$totp->getCurrentOtp(file_get_contents($argv[1]));',
        join(process.env.PORTAL_E2E_RUN!, 'exam-office.factor')], { encoding: 'utf8' });
    const [step, code] = output.trim().split(' ');

    return { step, code };
}

function marker(): string {
    return join(process.env.PORTAL_E2E_RUN!, 'exam-office.step');
}

function lastAcceptedStep(): string {
    return existsSync(marker()) ? readFileSync(marker(), 'utf8').trim() : '';
}

async function waitForNewStep(): Promise<{ step: string; code: string }> {
    const previous = lastAcceptedStep();
    for (let waited = 0; waited < 32; waited++) {
        const otp = currentStepAndOtp();
        if (otp.step !== previous) {
            return otp;
        }
        execFileSync('sleep', ['1']);
    }

    throw new Error('The authenticator step never advanced past the accepted window.');
}

let officeSession: string | null = null;

async function restoreOfficeSession(page: Page): Promise<boolean> {
    if (officeSession === null) {
        return false;
    }
    await page.context().addCookies(JSON.parse(officeSession));
    await page.goto('/dashboard');

    return !/\/login|\/security\/challenge$/.test(page.url());
}

/**
 * Signs the seeded examination officer in. The server rejects a code replayed inside a window it
 * already accepted, so a sign-in that lands in that window waits for the step to advance.
 *
 * The first sign-in per worker keeps its session cookies so later specs restore them instead of
 * spending another authenticator window.
 */
export async function loginOffice(page: Page) {
    if (await restoreOfficeSession(page)) {
        return;
    }
    await page.goto('/login');
    await page.locator('[name=email]').fill('exam-office@demo.example.test');
    await page.locator('[name=password]').fill('password');
    await page.getByRole('button', { name: /sign in/i }).click();

    let otp = currentStepAndOtp();
    if (otp.step === lastAcceptedStep()) {
        otp = await waitForNewStep();
    }
    writeFileSync(marker(), otp.step);

    await page.getByLabel('Authenticator code').fill(otp.code);
    await page.getByRole('button', { name: /verify code/i }).click();
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
    officeSession = JSON.stringify(await page.context().cookies());
}
