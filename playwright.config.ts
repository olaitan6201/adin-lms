import { defineConfig } from '@playwright/test';
import { mkdirSync, mkdtempSync } from 'node:fs';
import { resolve } from 'node:path';

const baseURL = `http://127.0.0.1:${process.env.PORTAL_TEST_PORT ?? '19173'}`;
const runRoot = resolve('.agent-work/browser-tests');
mkdirSync(runRoot, { recursive: true });
process.env.PORTAL_E2E_RUN ??= mkdtempSync(`${runRoot}/run-`);

export default defineConfig({
    testDir: 'tests/e2e',
    testIgnore: ['academic-core.spec.ts', 'academic-delivery-publication.spec.ts', 'placements.spec.ts'],
    workers: 1,
    forbidOnly: true,
    // Each shard owns a run directory, so a later shard cannot wipe the trace and screenshot an earlier one failed on.
    outputDir: resolve(process.env.PORTAL_E2E_RUN ?? runRoot, 'results'),
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE },
    },
    webServer: {
        command: 'bash tests/e2e/serve.sh',
        url: `${baseURL}/up`,
        reuseExistingServer: false,
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1366, height: 850 } } },
        {
            // Sprint 17 asks for the journeys at phone, tablet and desktop widths. An unrestricted third
            // project would run all forty record specs again, and those prove a figure rather than a width,
            // so the tablet project is scoped to the specs that are about reaching a screen at all.
            name: 'tablet',
            use: { viewport: { width: 834, height: 1112 }, hasTouch: true },
            testMatch: [
                'screen-reader-journey.spec.ts',
                'lowbandwidth-journey.spec.ts',
                'lowbandwidth-launch.spec.ts',
            ],
        },
        { name: 'phone', use: { viewport: { width: 390, height: 844 }, hasTouch: true } },
    ],
});
