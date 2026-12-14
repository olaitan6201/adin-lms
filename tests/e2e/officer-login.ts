import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

function currentStepAndOtp(role: string): { step: string; code: string } {
    const output = execFileSync('php', ['-r',
        'require "vendor/autoload.php"; $totp = new PragmaRX\\Google2FA\\Google2FA;'
        + ' echo $totp->getTimestamp()." ".$totp->getCurrentOtp(file_get_contents($argv[1]));',
        join(process.env.PORTAL_E2E_RUN!, `${role}.factor`)], { encoding: 'utf8' });
    const [step, code] = output.trim().split(' ');

    return { step, code };
}

function marker(role: string): string {
    return join(process.env.PORTAL_E2E_RUN!, `${role}.step`);
}

function lastAcceptedStep(role: string): string {
    return existsSync(marker(role)) ? readFileSync(marker(role), 'utf8').trim() : '';
}

async function waitForNewStep(role: string): Promise<{ step: string; code: string }> {
    const previous = lastAcceptedStep(role);
    for (let waited = 0; waited < 32; waited++) {
        const otp = currentStepAndOtp(role);
        if (otp.step !== previous) {
            return otp;
        }
        execFileSync('sleep', ['1']);
    }

    throw new Error(`The authenticator step for ${role} never advanced past the accepted window.`);
}

const sessions = new Map<string, string>();

async function restoreSession(role: string, page: Page): Promise<boolean> {
    const cookies = sessions.get(role);
    if (cookies === undefined) {
        return false;
    }
    await page.context().addCookies(JSON.parse(cookies));
    await page.goto('/dashboard');

    return !/\/login|\/security\/challenge$/.test(page.url());
}

/**
 * Returns a code from a step the server has not accepted yet for this account and records the step as
 * spent, so two specs sharing one fixture factor cannot each hand the same window to the server.
 */
export async function authenticatorCode(role: string): Promise<string> {
    let otp = currentStepAndOtp(role);
    if (otp.step === lastAcceptedStep(role)) {
        otp = await waitForNewStep(role);
    }
    writeFileSync(marker(role), otp.step, { mode: 0o600 });

    return otp.code;
}

async function submitCode(page: Page, role: string): Promise<boolean> {
    const code = page.getByLabel('Authenticator code');
    await code.waitFor({ timeout: 20_000 });
    await code.fill(await authenticatorCode(role));
    await page.getByRole('button', { name: /verify code/i }).click();

    return page.waitForURL((url) => !url.pathname.endsWith('/security/challenge'), { timeout: 10_000 })
        .then(() => true)
        .catch(() => false);
}

async function openSignInForm(page: Page, role: string) {
    await page.goto('/login');
    if (page.url().endsWith('/security/challenge')) {
        return;
    }
    await page.locator('[name=email]').waitFor({ timeout: 20_000 });
    await page.locator('[name=email]').fill(`${role}@demo.example.test`);
    await page.locator('[name=password]').fill('password');
    await page.getByRole('button', { name: /sign in/i }).click();
}

/**
 * Signs a seeded fixture account in with its password and time-based code. The server refuses a code
 * replayed inside a window it already accepted, so a refused code waits for the next step and retries.
 *
 * The first sign-in per worker keeps its session cookies so later specs restore them instead of
 * spending another authenticator window.
 */
export async function loginAs(page: Page, role: string) {
    if (await restoreSession(role, page)) {
        return;
    }
    sessions.delete(role);
    await openSignInForm(page, role);
    for (let attempt = 0; attempt < 3; attempt++) {
        if (await submitCode(page, role)) {
            sessions.set(role, JSON.stringify(await page.context().cookies()));

            return;
        }
    }

    throw new Error(`The authenticator code for ${role} was refused three times.`);
}

/**
 * Signs the seeded examination officer in. Each browser project has its own officer account because the
 * server refuses a code replayed inside a window it already accepted, so desktop and phone cannot both sign
 * one factor in from cold sessions. The project comes from the running test, so a spec never picks an
 * identity that belongs to the other viewport.
 */
export async function loginOffice(page: Page) {
    await loginAs(page, `exam-office-${test.info().project.name}`);
}

/**
 * Signs a fixture account in from the form instead of a cached session so a spec can read the workspace
 * landing the server gives that role. The code still comes from a step no other spec has spent.
 */
export async function signInTo(page: Page, role: string, destination: RegExp) {
    await openSignInForm(page, role);
    const code = page.getByLabel('Authenticator code');
    await code.waitFor({ timeout: 20_000 });
    await code.fill(await authenticatorCode(role));
    await page.getByRole('button', { name: /verify code/i }).click();
    await expect(page).toHaveURL(destination);
}
