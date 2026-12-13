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
    const password = page.getByRole('textbox', { name: 'Password', exact: true });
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
    await page.getByRole('link', { name: 'My courses', exact: true }).press('Enter');
    await expect(page.getByRole('heading', { name: 'My courses', exact: true })).toBeVisible();
    if (info.project.name === 'phone') {
        // A visit closes the drawer, so the rail only answers to accessibility queries while it is open again.
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    await expect(page.getByRole('navigation', { name: 'Primary' }).getByRole('link', { name: 'My courses' }))
        .toHaveAttribute('aria-current', 'page');
    if (info.project.name === 'phone') {
        await page.keyboard.press('Escape');
    }
    // The register names a card by the course code the institution publishes, not the offering reference.
    const card = page.getByRole('article').filter({ has: page.getByRole('heading', { name: /introduction to computing/i }) });
    await expect(card).toHaveCount(1);
    const openCourse = card.getByRole('link', { name: /^Continue/ });
    const outline = await openCourse.getAttribute('href');
    await openCourse.press('Enter');
    await expect(page).toHaveURL(outline!);
    // The player heads with the lesson being read, so the course reads in its eyebrow rather than a heading.
    await expect(page.getByText('DEMO-CSC101 · Lesson')).toBeVisible();
    const rail = page.getByRole('navigation', { name: 'Course content' });
    await expect(rail.getByRole('link')).toHaveCount(1);
    await rail.getByRole('link').press('Enter');
    await expect(page).toHaveURL(/#lesson-/);
    await expect(page.getByRole('heading', { name: 'Resources for this lesson' })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'First reading' })).toBeVisible();

    await page.goto('/student/assignments');
    // Below `sm` the register swaps its table rows for cards, so the entry is whichever twin is on screen.
    const entry = page.getByRole('row').filter({ hasText: assignment })
        .or(page.getByRole('listitem').filter({ hasText: assignment }));
    await expect(entry).toHaveCount(1);
    await entry.getByRole('link', { name: `Submit ${assignment}`, exact: true }).press('Enter');
    await expect(page.getByText('Due', { exact: true }).locator('..').locator('time')).toHaveText(due);
    const closing = page.getByText('Submissions close', { exact: true }).locator('..').locator('time');
    await expect(closing).toContainText(/\d{1,2}:\d{2}\s?(AM|PM)/);
    await expect(closing).not.toContainText(/GMT|UTC/);
    await expect(page.getByText(/Maximum 1 MiB \(1,048,576 bytes\)/)).toBeVisible();
    await page.getByLabel(/^Answer/).fill(reflection);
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
