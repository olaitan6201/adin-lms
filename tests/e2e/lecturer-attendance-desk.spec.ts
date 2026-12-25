import { attendanceRows, demoLearners, demoLecturer, demoOfferingId, dropClass, newClass } from './write-flow-db';
import { loginAs } from './officer-login';
import { expect, test, type Page } from '@playwright/test';

test.describe.configure({ timeout: 240_000 });

/** The desk keeps its register in a drawer, so the row action never leaves the class list. */
async function openDrawer(page: Page, title: string, learners: number) {
    await page.getByRole('row').filter({ hasText: title })
        .getByRole('button', { name: /Register/ }).click();
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 2, name: 'Register', exact: true })).toBeVisible();
    await expect(page.getByText(`${learners} enrolled students`)).toBeVisible();
}

async function save(page: Page) {
    await page.getByRole('button', { name: 'Save register' }).last().click();
}

/** The desk keeps the drawer open after a save, so the persisted row is the proof the write landed. */
function markOf(session: string, learner: string) {
    return attendanceRows(session).find((row) => String(row.user_id) === learner)?.status;
}

test('the lecturer saves a register from the drawer and the desk keeps it manual', async ({ page }) => {
    const offering = demoOfferingId();
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    const roster = demoLearners(50);
    try {
        await loginAs(page, 'lecturer');
        await page.goto(`/lecturer/attendance/${offering}`);
        await expect(page.getByRole('heading', { name: 'Class registers' })).toBeVisible({ timeout: 20_000 });
        await openDrawer(page, title, roster.length);
        await expect(page.getByRole('heading', { name: /session code|Controlled verification/ })).toHaveCount(0);
        await expect(page.getByRole('button', { name: /Issue code|Refresh code/ })).toHaveCount(0);

        await page.getByRole('button', { name: 'All present' }).click();
        await save(page);
        await expect(page.getByRole('status').filter({ hasText: 'Register saved and attendance updated.' }))
            .toBeVisible({ timeout: 20_000 });

        const saved = attendanceRows(session);
        expect(saved).toHaveLength(roster.length);
        expect(saved.every((row) => String(row.status) === 'present')).toBe(true);
        expect(saved.every((row) => String(row.method) === 'manual')).toBe(true);
    } finally {
        dropClass(session);
    }
});

test('the lecturer must explain a corrected mark before the drawer accepts it', async ({ page }) => {
    const offering = demoOfferingId();
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    const learner = demoLearners(1)[0];
    try {
        await loginAs(page, 'lecturer');
        await page.goto(`/lecturer/attendance/${offering}`);
        await expect(page.getByRole('heading', { name: 'Class registers' })).toBeVisible({ timeout: 20_000 });
        await openDrawer(page, title, demoLearners(50).length);
        await page.getByRole('button', { name: 'All present' }).click();
        await save(page);
        await expect(page.getByRole('status').filter({ hasText: 'Register saved and attendance updated.' }))
            .toBeVisible({ timeout: 20_000 });

        const group = page.getByRole('group', { name: learner.name });
        await expect(group.getByRole('button', { name: 'present', exact: true })).toHaveAttribute('aria-pressed', 'true');
        await group.getByRole('button', { name: 'absent', exact: true }).click();
        const reason = page.getByLabel(`Reason for correcting ${learner.name}`);
        await expect(reason).toBeVisible();
        await save(page);
        await expect(page.getByRole('status').filter({ hasText: 'Add a reason for every corrected mark.' }))
            .toBeVisible({ timeout: 20_000 });
        expect(markOf(session, learner.id)).toBe('present');

        await reason.fill('Left before the second half');
        await save(page);
        await expect.poll(() => markOf(session, learner.id), { timeout: 20_000 }).toBe('absent');
    } finally {
        dropClass(session);
    }
});

/**
 * The lecturer teaches the cohort they mark, so the drawer lists them under teaching staff: the cohort
 * sweep must leave them untouched, and their own presence must save through the same door.
 */
test('the drawer keeps teaching staff out of the cohort sweep and saves their own mark', async ({ page }) => {
    const offering = demoOfferingId();
    const session = newClass('held', -3);
    const title = `E2E held ${session.slice(0, 8)}`;
    const roster = demoLearners(50);
    const mentor = demoLecturer();
    try {
        await loginAs(page, 'lecturer');
        await page.goto(`/lecturer/attendance/${offering}`);
        await openDrawer(page, title, roster.length);
        await expect(page.getByRole('heading', { level: 2, name: 'Teaching staff', exact: true })).toBeVisible();
        await expect(page.getByText(/allocated to this offering/)).toBeVisible();

        const own = page.getByRole('group', { name: mentor.name, exact: true });
        await expect(own.getByRole('button', { name: 'present', exact: true })).toHaveAttribute('aria-pressed', 'false');

        await page.getByRole('button', { name: 'All present' }).click();
        await save(page);
        await expect(page.getByRole('status').filter({ hasText: 'Register saved and attendance updated.' }))
            .toBeVisible({ timeout: 20_000 });

        const swept = attendanceRows(session);
        expect(swept).toHaveLength(roster.length);
        expect(swept.some((row) => String(row.user_id) === mentor.id)).toBe(false);

        await own.getByRole('button', { name: 'present', exact: true }).click();
        await save(page);
        await expect.poll(() => markOf(session, mentor.id), { timeout: 20_000 }).toBe('present');
        expect(attendanceRows(session)).toHaveLength(roster.length + 1);
    } finally {
        dropClass(session);
    }
});
