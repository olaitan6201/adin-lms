import { expect, type Locator, type Page } from '@playwright/test';

/** A desk card, so a dialog that repeats its button label never makes a locator ambiguous. */
export function card(page: Page, title: string): Locator {
    return page.locator('.card').filter({ has: page.getByRole('heading', { name: title, exact: true, level: 2 }) });
}

/** The health card keeps the three kv entries the prototype lists under its two checks. */
export async function verifyHealthCard(page: Page) {
    const health = card(page, 'Structure health');
    await expect(health.getByText('Levels defined')).toBeVisible();
    await expect(health.getByText('Semesters per session')).toBeVisible();
    await expect(health.getByText('Oversight scope rule')).toBeVisible();
    await expect(health.getByText('Dean = faculty, HoD = department')).toBeVisible();
}
