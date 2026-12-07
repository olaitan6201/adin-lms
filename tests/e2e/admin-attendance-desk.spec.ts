import { dropClass, newClass } from './write-flow-db';
import { loginOffice } from './officer-login';
import { expect, test } from '@playwright/test';

test.describe.configure({ timeout: 150_000 });

/**
 * The officer's attendance desk is the class standing. A register is taken at the lecturer's own desk
 * (see lecturer-attendance-desk.spec.ts) or imported through the provider bridge, and the HTTP
 * boundaries an officer can still write are covered by tests/Feature/AdminAttendanceDeskWritesTest.php.
 */
test('the officer desk reads the class standing and offers no check-in code control', async ({ page }) => {
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    try {
        await loginOffice(page);
        await page.goto(`/admin/attendance/${session}/register`);
        await expect(page.getByRole('heading', { level: 1, name: title, exact: true })).toBeVisible({ timeout: 20_000 });
        await expect(page.getByRole('heading', { name: 'Attendance distribution' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Per-student history' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Manual session code' })).toHaveCount(0);
        await expect(page.getByRole('heading', { name: 'Controlled verification' })).toHaveCount(0);
        await expect(page.getByRole('button', { name: /Issue code|Refresh code/ })).toHaveCount(0);
    } finally {
        dropClass(session);
    }
});
