import { expect, test } from '@playwright/test';
import { observed, openHall, openPaper, paper, sitting, sitThePaper, hallControl } from './exam-fixture';

/**
 * The invigilation conditions met by hand, not by a dispatched event.
 *
 * `exam-visibility.spec.ts` drives the browser's own signals and so proves what the page does when it is told
 * something happened. This file asks what a candidate's real gestures can and cannot make Chrome 159 say, in a
 * window Playwright controls: the copy is stopped where a page is allowed to stop it, the press that opens a
 * full-screen sitting is spent before any attempt is charged, and a second tab produces only what the browser
 * itself reports. What this harness cannot produce at all is written down in `.agent-work` rather than asserted
 * as though the product had failed.
 */

test('a real keyboard copy is refused at the paper and reported once', async ({ page, context }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner, '{"observe_visibility":true,"prevent_copy":true}');
    const kept = 'a line the paper never gave up';
    try {
        await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        await openPaper(page, learner, attempt);
        const signals = observed(page, attempt);
        await page.evaluate((text) => navigator.clipboard.writeText(text), kept);
        await page.locator('h1:visible').first().dblclick({ position: { x: 24, y: 20 } });
        expect(await page.evaluate(() => String(window.getSelection()))).toContain('Visib');
        await page.keyboard.press('Control+c');
        await expect.poll(() => signals).toEqual(['exam.copy_attempt']);
        // The gesture reached the selection, the page was allowed to stop it, and nothing was written behind it.
        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(kept);
        const rows = db.prepare(`SELECT COUNT(*) AS n FROM audit_logs WHERE attempt_id=? AND action='exam.copy_attempt'`).get(attempt);
        expect(rows?.n).toBe(1);
    } finally {
        db.close();
    }
});

test('the full-screen press is spent before an attempt is charged, and a refused one charges nothing', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const fullscreen = '{"observe_visibility":true,"require_fullscreen":true}';
    const granted = sitting(`Full screen granted ${info.project.name}`, fullscreen);
    const refused = sitting(`Full screen refused ${info.project.name}`, fullscreen);
    try {
        await openHall(page, learner);
        const attempt = await sitThePaper(page, granted.title);
        // The gesture on the hall's own button is what bought full screen, and the paper arrived already in it.
        await expect.poll(() => page.evaluate(() => document.fullscreenElement !== null)).toBe(true);
        await expect(page.getByLabel('Full screen')).toContainText('The paper is in full screen');
        const sat = granted.db.prepare('SELECT acknowledged_at, ordinal FROM examination_attempts WHERE id=?').get(attempt);
        expect(typeof sat?.acknowledged_at).toBe('string');
        expect(sat?.ordinal).toBe(1);
        expect(granted.db.prepare('SELECT COUNT(*) AS n FROM examination_attempts WHERE exam_id=?').get(granted.exam)?.n).toBe(1);

        await page.evaluate(() => document.fullscreenElement && document.exitFullscreen());
        await page.goto('/student/exams');
        await expect.poll(() => page.evaluate(() => document.fullscreenElement === null)).toBe(true);
        await page.evaluate(() => {
            Element.prototype.requestFullscreen = () => Promise.reject(new TypeError('refused'));
        });
        await hallControl(page, `Accept the conditions — ${refused.title}`).click();
        await hallControl(page, `Sit now — ${refused.title}`).click();
        // A browser that will not grant full screen is answered in the hall, with no attempt written anywhere.
        await expect(page.getByText('would not grant it')).toBeVisible();
        expect(refused.db.prepare('SELECT COUNT(*) AS n FROM examination_attempts WHERE exam_id=?').get(refused.exam)?.n).toBe(0);
        expect(page.url()).toContain('/student/exams');
    } finally {
        granted.db.close();
        refused.db.close();
    }
});

test('a real trip to another tab reports only what the browser itself says', async ({ page, context }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const { db, attempt } = paper(learner, '{"observe_visibility":true,"block_tab_switching":true}');
    const signals = observed(page, attempt);
    const other = await context.newPage();
    try {
        await openPaper(page, learner, attempt);
        expect(await page.evaluate(() => document.hidden)).toBe(false);
        await other.goto('/up');
        await other.bringToFront();
        await page.waitForTimeout(1500);
        // Chrome gives Playwright each page its own window, so the paper may still be visible here. Whatever the
        // browser says is the whole of what the page reports: a departure it was never told about is a row the
        // hall would be inventing.
        const hidden = await page.evaluate(() => document.hidden);
        expect(signals).toEqual(hidden ? ['exam.page_hidden'] : []);
        const rows = db.prepare(`SELECT action FROM audit_logs WHERE attempt_id=? AND action IN ('exam.page_hidden','exam.window_blur')`,
        ).all(attempt).map(row => row.action);
        expect(rows).toEqual(hidden ? ['exam.page_hidden'] : []);
        await page.bringToFront();
        expect(await page.getByRole('heading', { level: 1 }).isVisible()).toBe(true);
    } finally {
        await other.close();
        db.close();
    }
});
