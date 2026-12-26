import { expect, test, type Page } from '@playwright/test';
import { HANDOUT, HANDOUT_FILE, supplyLectureWithCaptions } from './lowbandwidth-materials';
import { charge, deviceCopies, fetchInPage, pace, slowLink } from './lowbandwidth-profile';
import { demoOfferingId } from './write-flow-db';
import { sitting, sitThePaper } from './exam-fixture';

// Measured on the corrected profile: the study journey below runs its legs in 52 s, every leg paying 350 ms of
// round trip on top of the transfer its own bytes cost. This budget is the headroom a loaded shard needs.
test.describe.configure({ timeout: 300_000 });

const LECTURE = 'Slow-link lecture';
const HANDOUT_TITLE = 'Slow-link handout';
const PAPER = 'Thin-link sitting';

async function signIn(page: Page) {
    await page.locator('input[name=email]').fill('ada@demo.example.test');
    await page.locator('input[name=password]').fill('password');
    await page.locator('input[name=password]').press('Enter');
    await expect(page).toHaveURL(/\/student\/overview$/, { timeout: 90_000 });
}

test.describe('a learner on a classroom link', () => {
    // A controlling worker answers the shell from its own context, and a request the worker makes never reaches
    // `page.route` — measured: an unblocked page handed the profile zero requests while a blocked one held its
    // navigation for the whole delay. The journey is about that traffic, so the worker stands aside here.
    test.use({ serviceWorkers: 'block', actionTimeout: 60_000, navigationTimeout: 120_000 });

    test('LMS-17-02 a study session reaches every door on one megabit', async ({ page }, info) => {
        // One database serves every project in a shard, and this journey writes marks that do not come back: once
        // a version exists the register's door reads "View submission" instead of "Submit"
        // (app/Services/Student/StudentAssignmentRows.php:169), so a second width would find no door to open. The
        // study session therefore runs once per database, and the keep and launch legs below — which proved
        // themselves at all three projections — carry the width coverage.
        test.skip(info.project.name !== 'desktop', 'a study session is paid for once per run database');
        const lecture = supplyLectureWithCaptions();
        const paper = sitting(PAPER);
        await page.goto('/login');
        const link = await slowLink(page);
        const offering = demoOfferingId();
        const mark = pace();

        try {
            mark('sign-in');
            await signIn(page);
            expect(link.profiled(), 'no request was ever held, so nothing here crossed a thin link')
                .toBeGreaterThan(0);
            expect(link.slowest(), 'the profile is milder than the link it claims').toBeGreaterThanOrEqual(350);

            mark('player');
            await page.goto(`/student/courses/${offering}?lesson=${lecture.lessonId}#lesson-${lecture.lessonId}`);
            await expect(page.getByRole('heading', { name: LECTURE })).toBeVisible({ timeout: 60_000 });
            const reader = page.locator(`#resource-${lecture.lectureId}`);
            const handout = page.locator(`#resource-${lecture.handoutId}`);
            await expect(reader.locator('video')).toBeVisible({ timeout: 60_000 });
            await expect(handout).toBeVisible();
            const captions = await fetchInPage(page, await reader.locator('track').getAttribute('src'));
            expect(captions.status, 'the caption track was not served').toBe(200);
            expect(captions.type).toContain('text/vtt');
            expect(captions.body).toContain('WEBVTT');
            expect(captions.body.match(/-->/g)?.length).toBe(lecture.captionCues);

            const transcript = page.getByText(/slow connection still carries these words/, { exact: false });
            await expect(transcript).toBeHidden();
            await reader.getByRole('button', { name: 'Read transcript' }).press('Enter');
            await expect(transcript).toBeVisible();
            await expect(reader.getByRole('link', { name: 'Read timestamped captions' }))
                .toHaveAttribute('href', /caption=1/);

            const kept = await fetchInPage(page, await handout.getByRole('link', {
                name: `Download ${HANDOUT_TITLE} (revision 1)`,
            }).getAttribute('href'));
            expect(kept.status, 'the permitted handout never arrived').toBe(200);
            expect(kept.disposition).toContain('attachment');
            expect(kept.body).toBe(HANDOUT);
            // Reading and keeping are two permissions: the lecture plays, and nothing on the page offers its file.
            await expect(page.locator('[download]')).toHaveCount(1);

            const meter = page.getByRole('meter', { name: 'Content completed' });
            // One database serves every project in a shard, and `screen-reader-journey.spec.ts:120` marks a lesson
            // complete for this same learner, so the figure the session opens on is not this spec's to know. It can
            // still insist on what the thin link is supposed to carry: the write lands, and the meter moves.
            const before = Number(await meter.getAttribute('aria-valuenow'));
            expect(before, 'this lesson was already complete, so no leg here could move the meter').toBeLessThan(100);
            // The announcement is a toast that releases itself after a few seconds, so it is caught first.
            await page.getByRole('button', { name: 'Mark complete' }).press('Enter');
            await expect(page.getByText(/marked complete\./)).toBeVisible({ timeout: 90_000 });
            await expect
                .poll(() => meter.getAttribute('aria-valuenow').then((value) => Number(value)), { timeout: 60_000 })
                .toBeGreaterThan(before);
            await expect(page.getByText(/^Completed /)).toBeVisible();

            mark('assignment');
            await page.goto('/student/assignments');
            const entry = page.getByRole('row').filter({ hasText: 'Computing reflection' })
                .or(page.getByRole('listitem').filter({ hasText: 'Computing reflection' }));
            await expect(entry).toHaveCount(1);
            await entry.getByRole('link', { name: 'Submit Computing reflection', exact: true }).press('Enter');
            await page.getByLabel(/^Answer/).fill('A thin link changes what arrives, not what was written.');
            await page.getByRole('button', { name: /submit revision/i }).press('Enter');
            await expect(page.getByRole('status').filter({ hasText: 'Revision received.' }))
                .toBeVisible({ timeout: 60_000 });
            await page.reload();
            await expect(page.getByText('A thin link changes what arrives, not what was written.')).toBeVisible();

            mark('discussion');
            await page.goto(`/community/courses/${offering}`);
            await page.getByRole('link', { name: 'Computing seminar' }).press('Enter');
            await expect(page.getByRole('heading', { name: 'Computing seminar', exact: true })).toBeVisible();
            await page.getByLabel(/Message/).fill('Recap written on a classroom link.');
            await page.getByRole('button', { name: 'Post to discussion' }).press('Enter');
            await expect(page.getByText('Recap written on a classroom link.', { exact: true })).toBeVisible();

            mark('notices');
            await page.goto('/student/communication');
            await expect(page.getByRole('heading', { name: 'Communication', exact: true })).toBeVisible();
            await expect(page.getByRole('tab', { name: /Course forums/ })).toBeVisible();
            await expect(page.getByRole('tab', { name: /Messages/ })).toBeVisible();

            mark('cbt');
            await page.goto('/student/exams');
            const attempt = await sitThePaper(page, PAPER);
            expect(attempt).toMatch(/^[0-9a-f-]{36}$/);
            await expect(page.getByText('Describe the loop you would write for this bench.')).toBeVisible();
        } finally {
            charge(link);
            await link.stop();
            lecture.restore();
            paper.db.close();
        }
    });
});

test.describe('the same portal asked to keep a file', () => {
    test.use({ serviceWorkers: 'block', actionTimeout: 60_000, navigationTimeout: 120_000 });

    test('LMS-17-02 a handout crosses the thin link onto the device', async ({ page }) => {
        const lecture = supplyLectureWithCaptions();
        await page.goto('/login');
        const link = await slowLink(page);
        const mark = pace();

        try {
            mark('sign-in');
            await signIn(page);
            const held = link.profiled();

            mark('library');
            await page.goto('/student/downloads');
            const row = page.getByRole('row').filter({ hasText: HANDOUT_FILE });
            await expect(row).toHaveCount(1);
            // A recording is played rather than kept, so the thin link never offers it as a file to hold.
            await expect(page.getByRole('row').filter({ hasText: 'slow-link-lecture.webm' })).toHaveCount(0);

            mark('save');
            await row
                .getByRole('button', { name: `Save ${HANDOUT_FILE} on this device for offline use` })
                .press('Enter');
            await expect(page.getByText(`Saved ${HANDOUT_FILE} on this device.`)).toBeVisible({ timeout: 90_000 });
            expect(link.profiled(), 'the save crossed no request the link held').toBeGreaterThan(held);

            const copies = await deviceCopies(page);
            const ours = copies.filter((copy) => copy.filename === HANDOUT_FILE);
            expect(ours, 'the device library holds no copy of the handout').toHaveLength(1);
            expect(ours[0].body, 'the kept copy is not the bytes the register named').toBe(HANDOUT);
            expect(ours[0].bytes, 'the copy reports a size it does not hold').toBe(HANDOUT.length);
            expect(copies.some((copy) => copy.filename.endsWith('.webm')), 'a recording was kept as a file')
                .toBe(false);
        } finally {
            charge(link);
            await link.stop();
            lecture.restore();
        }
    });
});
