import { attendanceAuditRows, attendanceRows, AUDIT_ATTENDANCE, demoLearners, demoOfferingId, dropClass, newClass } from './write-flow-db';
import { record } from './write-flow-http';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

test.describe.configure({ timeout: 300_000 });

/** The register is a Drawer headed by the class title with the Card subtitle naming the roster size. */
async function registerIsOpen(page: Page, title: string, learners: number) {
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 2, name: 'Register', exact: true })).toBeVisible();
    await expect(page.getByText(`${learners} editable learners`)).toBeVisible();
}

/**
 * Drives the officer register the way a person does: open the drawer, pick a status, save, reopen.
 * The audit action is LearningEvent::AttendanceRecorded, whose wire value is "attendance.recorded".
 */
test('attendance desk: saving the register in the UI persists marks and audits them', async ({ page }) => {
    const learner = demoLearners(1)[0];
    const rosterSize = demoLearners(50).length;
    expect(learner, 'the demo offering must have at least one registered learner').toBeTruthy();
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    try {
        await loginAs(page, 'exam-office-desktop');
        await page.goto(`/admin/attendance/${session}/register`);
        await registerIsOpen(page, title, rosterSize);

        const group = page.getByRole('radiogroup', { name: learner.name });
        await expect(group).toHaveCount(1);
        await group.getByText('present', { exact: true }).click();
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Attendance saved.' })).toBeVisible({ timeout: 20_000 });
        await expect(page.getByRole('heading', { name: title, exact: true })).toHaveCount(0);

        const saved = attendanceRows(session);
        record(`attendance-ui | rows after UI save | ${JSON.stringify(saved)}`);
        expect(saved.length, 'the UI save must persist at least one mark').toBeGreaterThan(0);
        expect(String(saved[0].status)).toBe('present');
        expect(String(saved[0].method), 'a desk save is a manual mark').toBe('manual');
        expect(saved[0].recorded_by, 'the saving officer must be recorded').toBeTruthy();

        const audit = attendanceAuditRows(session);
        record(`attendance-ui | audit | ${JSON.stringify(audit)}`);
        expect(audit.length, 'a saved register must leave one audit entry per change').toBe(saved.length);
        expect(String(audit[0].action), 'the audit action is the LearningEvent wire value').toBe(AUDIT_ATTENDANCE);
        expect(String(audit[0].after)).toBe('present');
        expect(audit[0].actor_id, 'the audit entry must name the officer who saved it').toBeTruthy();

        await page.goto(`/admin/attendance/${session}/register`);
        await registerIsOpen(page, title, rosterSize);
        const present = page.getByRole('radiogroup', { name: learner.name }).getByRole('radio', { name: 'present' });
        await expect(present, 'the desk must reopen with the persisted mark selected').toBeChecked();
    } finally {
        dropClass(session);
    }
});

/** The learner reads their own mark from ClassroomWorkspace::props, never from a props leak. */
test('attendance desk: a saved mark reaches that learner on their classroom page', async ({ page, browser }) => {
    const roster = demoLearners(50);
    const ada = roster.find((learner) => learner.name === 'Ada Demo');
    expect(ada, 'DemoCampusSeeder must enrol Ada Demo in the demo offering').toBeTruthy();
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    try {
        await loginAs(page, 'exam-office-desktop');
        await page.goto(`/admin/attendance/${session}/register`);
        await registerIsOpen(page, title, roster.length);
        await page.getByRole('radiogroup', { name: ada!.name }).getByText('absent', { exact: true }).click();
        await page.getByRole('button', { name: 'Save register' }).last().press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'Attendance saved.' })).toBeVisible({ timeout: 20_000 });

        const learnerContext = await browser.newContext();
        const learnerPage: Page = await learnerContext.newPage();
        await learnerPage.goto('/login');
        await learnerPage.locator('[name=email]').fill('ada@demo.example.test');
        await learnerPage.locator('[name=password]').fill('password');
        await learnerPage.locator('button[type=submit]').press('Enter');
        await learnerPage.waitForURL(/\/student\/overview$/, { timeout: 30_000 });
        await learnerPage.goto(`/courses/${demoOfferingId()}/learning/classes`);
        await expect(learnerPage.getByRole('heading', { name: 'Classroom and attendance' })).toBeVisible();

        const row = learnerPage.getByRole('row').filter({ hasText: title });
        await expect(row).toHaveCount(1);
        const cell = row.locator('td').nth(4);
        const shown = (await cell.textContent())?.trim() ?? '';
        record(`attendance-learner | classroom register cell | ${shown}`);
        expect(shown, 'the learner must see the mark the officer saved').toBe('absent');
        await learnerContext.close();
    } finally {
        dropClass(session);
    }
});
