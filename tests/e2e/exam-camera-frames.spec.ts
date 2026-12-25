import { expect, test } from '@playwright/test';
import { hallControl, openHall, sitting, sitThePaper } from './exam-fixture';
import { signInTo } from './officer-login';

/**
 * The camera half of a sitting, taken through the doors a candidate actually uses.
 *
 * Chrome is started with a synthetic camera, so the frame that reaches the hall is real JPEG from a real
 * `getUserMedia` — what is not real is the face. Nothing here is switched on by a fixture: the start door
 * refuses before the conditions are read, the notice says the camera is off until the candidate presses it, one
 * press buys exactly one frame, and the only reader of that frame is the desk that marks the paper.
 */
test.use({
    launchOptions: {
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE,
        args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'],
    },
});

test.describe.configure({ timeout: 150_000 });

test('the start door stays shut until the conditions are read, then one press stores one frame', async ({ page }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const title = `Camera paper ${info.project.name}`;
    const { db, exam } = sitting(title, '{"observe_visibility":true,"record_snapshots":true}');
    try {
        await openHall(page, learner);
        await hallControl(page, `Sit now — ${title}`).click();
        // A sitting that takes pictures of a candidate is a sitting whose rules were read, and the hall says so.
        await expect(page.getByText('Read and accept the examination rules before you start.')).toBeVisible();
        expect(db.prepare('SELECT COUNT(*) AS n FROM examination_attempts WHERE exam_id=?').get(exam)?.n).toBe(0);
        const attempt = await sitThePaper(page, title);
        const notice = page.getByLabel('Camera frames');
        await expect(notice).toContainText('The camera is off until you allow it.');
        expect(db.prepare('SELECT COUNT(*) AS n FROM attempt_observations WHERE examination_attempt_id=?').get(attempt)?.n).toBe(0);
        const stored = page.waitForResponse(response => response.url().endsWith('/observations') && response.status() === 201);
        await notice.getByRole('button', { name: 'Allow the camera' }).click();
        await stored;
        await expect(notice).toContainText('The hall has stored 1 frame from this page.');
        await expect(notice).toContainText('The camera opens for the moment a frame is taken');
        // The candidate is never shown themselves: the capture surface is built, used and dropped outside the page.
        expect(await page.locator('img[src*="observations"], video, canvas').count()).toBe(0);
        const frame = db.prepare('SELECT trigger, bytes FROM attempt_observations WHERE examination_attempt_id=?').get(attempt);
        expect(frame?.trigger).toBe('start');
        expect(Number(frame?.bytes)).toBeGreaterThan(0);
        // Nothing else was captured for this sitting: one run database serves every spec, so the count is scoped
        // to the paper's own attempts rather than the whole table.
        const frames = db.prepare(`SELECT COUNT(*) AS n FROM attempt_observations WHERE examination_attempt_id IN
            (SELECT id FROM examination_attempts WHERE exam_id=?)`).get(exam);
        expect(frames?.n).toBe(1);
    } finally {
        db.close();
    }
});

test('the desk that marks the paper is the desk that can open its frame', async ({ page, browser }, info) => {
    const learner = `exam-learner-${info.project.name}`;
    const reviewer = `exam-reviewer-${info.project.name}`;
    const title = `Reviewed frames ${info.project.name}`;
    const { db, exam } = sitting(title, '{"observe_visibility":true,"record_snapshots":true}');
    const staff = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });
    try {
        await openHall(page, learner);
        const attempt = await sitThePaper(page, title);
        const stored = page.waitForResponse(response => response.url().endsWith('/observations') && response.status() === 201);
        await page.getByLabel('Camera frames').getByRole('button', { name: 'Allow the camera' }).click();
        await stored;
        expect(db.prepare('SELECT COUNT(*) AS n FROM attempt_observations WHERE examination_attempt_id=?').get(attempt)?.n).toBe(1);
        await signInTo(staff, reviewer, /\/lecturer\/overview$/);
        await staff.goto(`/examinations/${exam}/integrity`);
        const thumb = staff.getByRole('img', { name: /^Camera frame from/ });
        await expect(thumb).toBeVisible();
        // The mark gate let this reader have the bytes, and they are a picture rather than a broken frame.
        expect(await thumb.evaluate(node => (node as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
        const url = await thumb.getAttribute('src');
        await thumb.click();
        await expect(staff.getByRole('heading', { name: 'Camera frame', level: 2, exact: true })).toBeVisible();
        await expect(staff.getByText('Nothing compared, scored or judged it')).toBeVisible();
        expect(await staff.getByRole('dialog').getByRole('img').evaluate(node => (node as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
        // A frame is read through the mark gate, so a browser that never signed in is turned away at the door.
        const stranger = await browser.newPage({ baseURL: info.project.use.baseURL });
        const anonymous = await stranger.request.get(url!, { maxRedirects: 0 });
        expect(anonymous.status()).toBe(302);
        expect(anonymous.headers()['location']).toContain('/login');
        await stranger.close();
    } finally {
        await staff.close();
        db.close();
    }
});
