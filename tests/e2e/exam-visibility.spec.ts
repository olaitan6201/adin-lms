import { expect, test } from '@playwright/test';
import { hide, loginWithPassword, observed, openPaper, paper } from './exam-fixture';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

test.use({ serviceWorkers: 'block' });

test('replays a committed signal after a lost response and reload', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner);
    try {
        await openPaper(page, learner, attempt);
        const ids: string[] = [];
        await page.route(`**/attempts/${attempt}/visibility-signal`, async route => {
            const body = route.request().postDataJSON();
            expect(Object.keys(body).sort()).toEqual(['event', 'observation_id']);
            expect(body.event).toBe('exam.page_hidden');
            ids.push(body.observation_id);
            if (ids.length === 1) {
                expect((await route.fetch()).status()).toBe(204);
                await route.abort('failed');
            } else await route.continue();
        });
        const failure = page.waitForEvent('requestfailed', req => req.url().endsWith('/visibility-signal'));
        await hide(page);
        await failure;
        const ack = page.waitForResponse(resp => resp.url().endsWith('/visibility-signal') && resp.status() === 204);
        await page.reload();
        await ack;
        await expect.poll(() => page.evaluate(key => sessionStorage.getItem(key), `exam-visibility:${attempt}`)).toBeNull();
        expect(ids).toEqual([ids[0], ids[0]]);
        const result = db.prepare(`SELECT COUNT(*) AS n FROM audit_logs WHERE attempt_id=? AND action='exam.page_hidden'`).get(attempt);
        expect(result?.n).toBe(1);
    } finally {
        db.close();
    }
});

test('bounds transient retries and reports an unconfirmed delivery', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner);
    try {
        await openPaper(page, learner, attempt);
        const ids: string[] = [];
        await page.route(`**/attempts/${attempt}/visibility-signal`, async route => {
            ids.push(route.request().postDataJSON().observation_id);
            await route.fulfill({ status: 503 });
        });
        await hide(page);
        await expect(page.getByRole('status').filter({ hasText: 'could not be confirmed' })).toBeVisible({ timeout: 22000 });
        await page.evaluate(() => window.dispatchEvent(new Event('online')));
        expect(ids).toHaveLength(4);
        expect(new Set(ids).size).toBe(1);
    } finally {
        db.close();
    }
});

test('keeps an offline observation scoped to its attempt and shows receipt time after recovery', async ({ page, context, browser }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const reviewer = `exam-reviewer-${info.project.name}`;
    const staff = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });
    const first = paper(learner);
    const second = paper(learner);
    const key = `exam-visibility:${first.attempt}`;
    try {
        await loginWithPassword(staff, reviewer);
        const otp = execFileSync('php', ['-r',
            'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(file_get_contents($argv[1]));',
            resolve(process.env.PORTAL_E2E_RUN!, `${reviewer}.factor`)], { encoding: 'utf8' });
        await staff.getByLabel('Authenticator code').fill(otp);
        await staff.getByRole('button', { name: /verify code/i }).click();
        // The reviewer account carries a lecturer profile, so its sign-in lands on the staff overview.
        await expect(staff).toHaveURL(/\/lecturer\/overview$/);
        await openPaper(page, learner, first.attempt);
        await context.setOffline(true);
        await hide(page);
        const stored = await page.evaluate(key => sessionStorage.getItem(key), key);
        const pending = JSON.parse(stored!);
        expect(Object.keys(pending).sort()).toEqual(['id', 'sends']);
        expect(pending.sends).toBe(0);
        await staff.goto(`/examinations/${first.exam}/integrity`);
        await expect(staff.getByText('No observations recorded.')).toBeVisible();
        const ack = page.waitForResponse(resp => resp.url().endsWith(`${first.attempt}/visibility-signal`) && resp.status() === 204);
        await context.setOffline(false);
        await ack;
        await expect.poll(() => page.evaluate(key => sessionStorage.getItem(key), key)).toBeNull();
        expect(JSON.parse(first.db.prepare('SELECT visibility_receipts FROM examination_attempts WHERE id=?').get(first.attempt)?.visibility_receipts as string)).toEqual([pending.id]);
        await staff.reload();
        const observation = staff.getByRole('article').filter({ has: staff.getByRole('heading', { name: `EXAM/${info.project.name} · Attempt 1` }) });
        await expect(observation.getByText(/^Report received ·/)).toBeVisible();
        await expect(staff.getByText(/If the learner was offline, the page may have become hidden earlier/)).toBeVisible();
        const audit = first.db.prepare("SELECT occurred_at FROM audit_logs WHERE attempt_id=? AND action='exam.page_hidden'").get(first.attempt);
        const displayed = await observation.locator('time').getAttribute('datetime');
        expect(Date.parse(displayed!)).toBe(Date.parse(`${audit?.occurred_at}Z`));
        // A receipt for a different paper in the same tab is never drained by this paper.
        await page.goto(`/attempts/${second.attempt}`);
        await page.evaluate(([key, value]) => sessionStorage.setItem(key, value), [key, stored!]);
        await page.reload();
        await expect(page.getByLabel('Exam conditions')).toBeVisible();
        expect(await page.evaluate(key => sessionStorage.getItem(key), key)).toBe(stored);
        // Reload may itself hide the second paper, generating its own legitimate receipt.
        const other = second.db.prepare('SELECT visibility_receipts FROM examination_attempts WHERE id=?').get(second.attempt);
        expect(JSON.parse((other?.visibility_receipts as string | null) ?? '[]')).not.toContain(pending.id);
    } finally {
        await staff.close();
        first.db.close();
        second.db.close();
    }
});

test('reports each browser condition the hall switched on, once per kind', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const strict = '{"observe_visibility":true,"prevent_copy":true,"prevent_print":true,"block_devtools":true}';
    const { db, attempt } = paper(learner, strict);
    try {
        await openPaper(page, learner, attempt);
        const events = observed(page, attempt);
        const conditions = page.getByLabel('Exam conditions');
        await conditions.click({ button: 'right' });
        await expect.poll(() => events).toEqual(['exam.copy_attempt']);
        // A storm of gestures inside the hall's own recording window is one observation, not a row each.
        await conditions.click({ button: 'right' });
        await conditions.click({ button: 'right' });
        expect(events).toEqual(['exam.copy_attempt']);
        await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
        await expect.poll(() => events).toEqual(['exam.copy_attempt', 'exam.print_attempt']);
        await page.keyboard.press('Control+p');
        // The shortcut is stopped where the browser allows it, and the print already reported is not counted twice.
        const another = await page.waitForResponse(resp => resp.url().endsWith('/visibility-signal'), { timeout: 1500 })
            .then(() => true)
            .catch(() => false);
        expect(another).toBe(false);
        await page.keyboard.press('F12');
        await expect.poll(() => events).toEqual(['exam.copy_attempt', 'exam.print_attempt', 'exam.devtools_open']);
        for (const action of ['exam.copy_attempt', 'exam.print_attempt', 'exam.devtools_open']) {
            const row = db.prepare('SELECT COUNT(*) AS n FROM audit_logs WHERE attempt_id=? AND action=?').get(attempt, action);
            expect(row?.n).toBe(1);
        }
    } finally {
        db.close();
    }
});

test('states the full screen condition without holding the paper hostage', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner, '{"observe_visibility":true,"require_fullscreen":true}');
    const faults: string[] = [];
    page.on('pageerror', error => faults.push(error.message));
    try {
        await openPaper(page, learner, attempt);
        const gate = page.getByLabel('Full screen');
        await expect(gate).toContainText('sat in full screen');
        await gate.getByRole('button', { name: 'Enter full screen' }).click();
        await expect.poll(() => page.evaluate(() => document.fullscreenElement !== null)).toBe(true);
        await expect(gate).toContainText('The paper is in full screen');
        const signals = observed(page, attempt);
        // A candidate leaves through browser chrome this harness has no keys for; the exit API produces
        // the same fullscreenchange the page watches.
        await page.evaluate(() => document.exitFullscreen());
        await expect.poll(() => signals).toEqual(['exam.fullscreen_exit']);
        await expect(gate.getByRole('button', { name: 'Return to full screen' })).toBeVisible();
        await page.evaluate(() => {
            Element.prototype.requestFullscreen = () => Promise.reject(new TypeError('refused'));
        });
        // A refused request is answered in the notice and never reaches the paper as a fault.
        await gate.getByRole('button', { name: 'Return to full screen' }).click();
        await expect(gate).toContainText('would not give this paper full screen');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        expect(faults).toEqual([]);
        const row = db.prepare("SELECT COUNT(*) AS n FROM audit_logs WHERE attempt_id=? AND action='exam.fullscreen_exit'").get(attempt);
        expect(row?.n).toBe(1);
    } finally {
        db.close();
    }
});

test('stops watching once the hall answers that the attempt is closed', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner);
    try {
        await openPaper(page, learner, attempt);
        const events: string[] = [];
        await page.route(`**/attempts/${attempt}/visibility-signal`, async route => {
            events.push(route.request().postDataJSON().event);
            await route.fulfill({ status: 409 });
        });
        await hide(page);
        await expect(page.getByText('The hall has ended this attempt.')).toBeVisible();
        await hide(page);
        await page.evaluate(() => window.dispatchEvent(new Event('online')));
        expect(events).toEqual(['exam.page_hidden']);
        expect(await page.evaluate(key => sessionStorage.getItem(key), `exam-visibility:${attempt}`)).toBeNull();
    } finally {
        db.close();
    }
});
