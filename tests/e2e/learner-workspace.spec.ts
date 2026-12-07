import { expect, test as base } from '@playwright/test';

const test = base.extend({
    timezoneId: async ({ hasTouch }, use) => {
        await use(hasTouch ? 'America/New_York' : 'Asia/Kolkata');
    },
});

test('a registered learner can find a course and submit a persisted revision', async ({ page }, info) => {
    const learner = `workspace-learner-${info.project.name}`;
    const assignment = `Computing reflection · workspace ${info.project.name}`;
    const reflection = `${learner}: a timetable takes available hours as input and returns a study plan.`;

    await page.goto('/login');
    await page.locator('input[name="email"]').fill(`${learner}@demo.example.test`);
    const password = page.getByLabel('Password', { exact: true });
    await password.fill('incorrect-password');
    await password.press('Enter');
    const invalid = page.getByLabel('Email, matric number or staff ID');
    await expect(invalid).toBeFocused();
    await expect(invalid).toHaveAccessibleDescription(/credentials/i);
    await expect(password).toHaveValue('');
    await invalid.press('Tab');
    await expect(password).toBeFocused();
    await password.fill('password');
    await password.press('Enter');
    await expect(page).toHaveURL(/\/student\/overview$/);
    await page.goto('/dashboard');
    await expect(page.getByRole('heading', { name: 'My study desk' })).toBeVisible();
    const week = page.getByRole('list', { name: 'This week, Monday through Sunday' });
    await expect(week.getByRole('listitem')).toHaveCount(7);
    await expect(week.locator('[aria-current="date"]')).toContainText('Today');
    await expect(page.getByText(assignment, { exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'View assignment', exact: true })).toBeVisible();

    const due = await page.locator('li').filter({ has: page.getByRole('heading', { name: assignment }) })
        .locator('time').innerText();
    expect(due).toMatch(/\d{1,2}:\d{2}\s?(AM|PM)/);
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    await page.getByRole('link', { name: 'Search courses', exact: true }).press('Enter');
    await page.getByLabel('Course search', { exact: true }).fill(`Z-CSC101-workspace-${info.project.name}`);
    await page.getByLabel('Course search', { exact: true }).press('Enter');
    await page.getByRole('link', { name: /introduction to computing/i }).press('Enter');
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    await expect(page.getByRole('navigation', { name: 'Primary' }).getByRole('link', { name: 'My courses' }))
        .toHaveAttribute('aria-current', 'location');
    if (info.project.name === 'phone') {
        await page.keyboard.press('Escape');
    }
    await expect(page.getByRole('heading', { name: /introduction to computing/i }).first()).toBeVisible();
    await page.getByRole('link', { name: 'Open lesson' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'First reading' })).toBeVisible();
    await page.getByRole('link', { name: 'Return to course activities' }).press('Enter');

    const activity = page.getByRole('navigation', { name: 'Course sequence' }).getByRole('listitem')
        .filter({ hasText: assignment });
    await expect(activity.locator('time')).toHaveText(due);
    await activity.getByRole('link', { name: assignment }).press('Enter');
    await expect(page.getByText('Due', { exact: true }).locator('..').locator('time')).toHaveText(due);
    const closing = page.getByText('Submissions close', { exact: true }).locator('..').locator('time');
    await expect(closing).toContainText(/\d{1,2}:\d{2}\s?(AM|PM)/);
    await expect(closing).not.toContainText(/GMT|UTC/);
    await expect(page.getByText(/Maximum 1 MiB \(1,048,576 bytes\)/)).toBeVisible();
    await page.getByLabel('Answer', { exact: true }).fill(reflection);
    await page.getByRole('button', { name: /submit revision/i }).press('Enter');
    await expect(page.getByRole('status').filter({ hasText: 'Revision received.' })).toBeVisible();
    await page.getByRole('link', { name: 'View submission history' }).press('Enter');
    await expect(page.getByText(/receipt:/i).first()).toBeVisible();

    await page.reload();
    await expect(page.getByText(reflection, { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);

    await page.goto('/dashboard');
    await expect(page.getByRole('heading', { name: 'My study desk' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'View assignment', exact: true })).toHaveCount(0);
});
