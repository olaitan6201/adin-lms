import { expect, test } from '@playwright/test';

// The lecturer gradebook is still a demo screen; the live officer desk owns the published result path.
test('a lecturer cannot confirm publication or approve from the demo gradebook', async ({ page }) => {
    await page.goto('/lecturer/gradebook');
    await page.getByRole('button', { name: 'Publish results' }).first().click();
    await expect(page.getByRole('dialog')).toContainText('reserved for the authorised examination officer');
    await expect(page.getByRole('button', { name: 'Confirm publication' })).toHaveCount(0);
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Second marker' }).click();
    await expect(page.getByRole('option', { name: 'Approve', exact: true })).toHaveCount(0);
});
