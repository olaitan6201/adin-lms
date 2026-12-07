import { expect, test } from '@playwright/test';

const CLOSING_NOTE = 'Open your browser’s downloads to find a saved file. If your lecturer replaces it, download the new version here. Copies on your device do not update automatically.';

test('a student with no downloadable files sees an empty library', async ({ page }, info) => {
    await page.goto('/student/downloads');
    await expect(page).toHaveURL(/\/login$/);
    await page.locator('[name=email]').fill(`workspace-learner-${info.project.name}@demo.example.test`);
    await page.locator('[name=password]').fill('password');
    await page.locator('[name=password]').press('Enter');

    await expect(page.getByRole('heading', { name: 'Offline downloads', exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Available to download', exact: true })).toBeVisible();
    // The named region belongs to the table scroller only, so an empty register has none.
    await expect(page.getByRole('region', { name: 'Course files you can download', exact: true })).toHaveCount(0);
    const library = page.getByRole('main');
    await expect(library.getByText('No files are available to download yet', { exact: true })).toBeVisible();
    await expect(library.getByRole('link')).toHaveCount(0);
    await expect(library.getByText(CLOSING_NOTE, { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});
