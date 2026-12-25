import { expect, test, type Page } from '@playwright/test';
import { charge, pace, slowLink } from './lowbandwidth-profile';

// Measured: the throttled launch takes about a minute, most of it the shell's own chunks.
test.describe.configure({ timeout: 300_000 });
// Without a bound, a control that never arrives would hold the test for its whole budget.
test.use({ actionTimeout: 60_000, navigationTimeout: 120_000 });

async function signIn(page: Page) {
    await page.locator('input[name=email]').fill('ada@demo.example.test');
    await page.locator('input[name=password]').fill('password');
    await page.locator('input[name=password]').press('Enter');
    await expect(page).toHaveURL(/\/student\/overview$/, { timeout: 90_000 });
}

/**
 * The launch, and the limit it does not cross.
 *
 * `public/portal-worker.js` writes nothing at install: it deletes `adin-public-fixtures:*` on activate, and only
 * reads `adin-saved-materials:<owner>` when a material fetch fails. The sole writer of that library is the
 * learner's own `Save for offline`, so the shell is fetched on every launch and a thin link still costs a thin
 * link. A change that precaches the shell has to change the second claim here, not quietly pass it.
 */
test('LMS-17-02 the portal launches on a thin link and still holds no cached shell', async ({ page }) => {
    await page.goto('/login');
    const link = await slowLink(page);
    const mark = pace();

    try {
        mark('sign-in');
        await signIn(page);
        expect(link.profiled(), 'the launch crossed no request the link held').toBeGreaterThan(0);

        mark('worker');
        await page.evaluate(() => navigator.serviceWorker.ready.then(() => true));
        await page.reload();
        await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller)), {
            timeout: 90_000,
            message: 'the launch never took control of the page',
        }).toBe(true);
        await expect(page.getByRole('heading', { name: 'Continue learning' })).toBeVisible({ timeout: 60_000 });
        mark('controlled');

        const addresses = await page.evaluate(async () => {
            const held: string[] = [];
            for (const name of await caches.keys()) {
                for (const key of await (await caches.open(name)).keys()) {
                    held.push(key.url);
                }
            }

            return held;
        });
        expect(addresses.filter((address) => address.includes('/build/assets/')), 'the launch cached a shell')
            .toHaveLength(0);
    } finally {
        charge(link);
        await link.stop();
    }
});
