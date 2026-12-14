import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';

import { demoOfferingId } from './write-flow-db';

// The flow signs two accounts in, saves two authored lessons and follows three player visits. Measured at
// 23s on desktop and 19s on phone, so the 30s default budget has no room left for a busy host.
test.describe.configure({ timeout: 90_000 });

test('a learner follows the prerequisite link and unlocks the next reading', async ({ page, browser }, info) => {
    const author = `lesson-${info.project.name}`;
    const learner = info.project.name === 'desktop' ? 'ada' : 'tunde';
    const prior = `Orientation · ${info.project.name}`;
    const next = `Field notes · ${info.project.name}`;
    await page.goto('/login');
    await page.locator('[name=email]').fill(`${author}@demo.example.test`);
    await page.locator('[name=password]').fill('password');
    await page.locator('[name=password]').press('Enter');
    const otp = execFileSync('php', ['-r',
        'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(file_get_contents($argv[1]));',
        join(process.env.PORTAL_E2E_RUN!, `${author}.factor`)], { encoding: 'utf8' });
    await page.getByLabel('Authenticator code').fill(otp);
    await page.getByRole('button', { name: /verify code/i }).click();
    await expect(page).toHaveURL(/lecturer\/overview$/);
    const content = `/courses/${demoOfferingId()}/learning`;
    await page.goto(content);
    for (const title of [prior, next]) {
        const trigger = page.getByRole('button', { name: 'Author a lesson', exact: true });
        const create = page.locator('[data-slot="collapsible"]').filter({ has: trigger });
        await trigger.press('Enter');
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        await expect(trigger).toBeFocused();
        await create.getByRole('textbox', { name: 'Title', exact: true }).fill(title);
        await create.getByLabel('Publication').selectOption('1');
        if (title === next) {
            await create.getByLabel('Require completion of').selectOption({
                label: await create.locator('option').filter({ hasText: prior }).innerText(),
            });
            await create.getByRole('textbox', { name: /Lesson text/ }).fill('Measure the stream depth.');
            await create.locator('input[name=duration_minutes]').fill('31');
        }
        await create.getByRole('button', { name: 'Save lesson' }).press('Enter');
        await expect(page.getByRole('heading', { name: new RegExp(title) })).toBeVisible();
    }

    const student = await browser.newPage({ baseURL: info.project.use.baseURL, viewport: info.project.use.viewport });
    try {
        await student.goto('/login');
        await student.locator('[name=email]').fill(`${learner}@demo.example.test`);
        await student.locator('[name=password]').fill('password');
        await student.locator('[name=password]').press('Enter');
        await expect(student).toHaveURL(/\/student\/overview$/);
        await student.goto(`/student/courses/${demoOfferingId()}`);
        const rail = student.getByRole('navigation', { name: 'Course content' });
        const card = (title: string) => student.locator('section').filter({
            has: student.getByRole('heading', { name: new RegExp(title) }),
        });
        await rail.getByRole('link', { name: new RegExp(next) }).press('Enter');
        await expect(card(next).getByText(/Locked ·/)).toBeVisible();
        await expect(card(next).getByRole('button')).toHaveCount(0);
        await expect(card(next).getByText('Measure the stream depth.')).toHaveCount(0);
        await card(next).getByText(/Locked ·/).getByRole('link', { name: prior, exact: true }).press('Enter');
        await expect(student).toHaveURL(/#lesson-/);
        await card(prior).getByRole('button', { name: 'Mark complete' }).press('Enter');
        await expect(card(prior).getByText('Completed')).toBeVisible();
        await rail.getByRole('link', { name: new RegExp(next) }).press('Enter');
        await expect(card(next).getByText('Measure the stream depth.')).toBeVisible();
        await expect(card(next).getByText(/· 31 minutes/)).toBeVisible();
        await expect(card(next).getByRole('button', { name: 'Mark complete' })).toBeVisible();
    } finally {
        await student.close();
    }
});
