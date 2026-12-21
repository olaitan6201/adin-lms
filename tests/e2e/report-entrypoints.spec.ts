import { expect, test } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { examDatabase, loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';

let errors: string[];

test.beforeEach(({ page }) => {
    errors = [];
    page.on('pageerror', error => errors.push(error.message));
});

test.afterEach(async ({ page }, info) => {
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: info.outputPath('report-entrypoint.png'), fullPage: true });
});

test('the authorized admin rail opens sign-in history without offering it to other officers', async ({ page, context }, info) => {
    await loginAs(page, `brand-${info.project.name}`);
    await page.goto('/admin/overview');
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    const history = page.getByRole('link', { name: 'Sign-in history', exact: true });
    await expect(history).toBeVisible();
    await history.focus();
    await history.press('Enter');
    await expect(page.getByRole('heading', { name: 'Sign-in history', exact: true })).toBeVisible();
    await expect(page).toHaveURL(/\/security\/login-events$/);
    await context.clearCookies();
    await loginAs(page, `structure-${info.project.name}`);
    await page.goto('/admin/overview');
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    await expect(history).toHaveCount(0);
});

test('a pending outline row opens its exact course context with the keyboard', async ({ page }, info) => {
    const db = examDatabase();
    const course = db.prepare("SELECT id,code FROM courses WHERE code='DEMO-CSC101'").get()!;
    const revision = randomUUID();
    const later = randomUUID();
    db.prepare(`INSERT INTO course_revisions (id,course_id,revision_number,title,description,standard_units,status)
        VALUES (?,?,1,'Pending outline','Review this outline.',3,'reviewed')`).run(revision, course.id);
    // The desk falls back to the highest revision a course holds when an address names none, and only a reviewed
    // revision reaches the queue. A later approved one stays off the queue and makes the opened record below the
    // row's own revision rather than merely the newest the course has.
    db.prepare(`INSERT INTO course_revisions (id,course_id,revision_number,title,description,standard_units,status)
        VALUES (?,?,2,'Later outline','Approved without review.',3,'approved')`).run(later, course.id);
    try {
        await loginAs(page, `quality-desk-${info.project.name}`);
        await page.goto('/admin/qa');
        const row = page.getByRole('link', {
            name: `Course outline revision: ${course.code} · r1`, exact: true,
        });
        await expect(row).toHaveAttribute('href', `/admin/academic-core?course=${course.id}&revision=${revision}`);
        await row.focus();
        await row.press('Enter');
        await expect(page).toHaveURL(new RegExp(`course=${course.id}&revision=${revision}$`));
        await expect(page.getByRole('heading', { name: `${course.code} · Pending outline`, exact: true })).toBeVisible();
        await expect(page.getByRole('main')).toContainText(String(course.code));
    } finally {
        db.prepare('DELETE FROM course_revisions WHERE id IN (?,?)').run(revision, later);
        db.close();
    }
});

test('learner and lecturer parent screens open their authorized course partners', async ({ page, context }, info) => {
    const db = examDatabase();
    const learnerOffering = db.prepare('SELECT id FROM offerings WHERE external_offering_id=?')
        .get(`Z-CSC101-workspace-${info.project.name}`)!;
    const lecturerOffering = db.prepare('SELECT id FROM offerings WHERE external_offering_id=?')
        .get(`Z-CSC101-dashboard-${info.project.name}`)!;
    db.close();
    await loginWithPassword(page, `workspace-learner-${info.project.name}`);
    await expect(page).toHaveURL(/\/student\/overview$/);
    await page.goto(`/student/courses/${learnerOffering.id}`);
    const shelf = page.getByRole('link', { name: 'Library and tools', exact: true });
    await expect(shelf).toHaveAttribute('href', `/courses/${learnerOffering.id}/integrations`);
    await shelf.focus();
    await shelf.press('Enter');
    await expect(page.getByRole('heading', { name: 'Course partners', exact: true })).toBeVisible();
    await context.clearCookies();
    await loginAs(page, `dashboard-lecturer-${info.project.name}`);
    await page.goto(`/lecturer/courses/${lecturerOffering.id}`);
    await page.getByRole('button', { name: 'Actions', exact: true }).press('Enter');
    const partners = page.getByRole('menuitem', { name: 'Library and tools', exact: true });
    await expect(partners).toHaveAttribute('href', `/courses/${lecturerOffering.id}/integrations`);
    await partners.press('Enter');
    await expect(page.getByRole('heading', { name: 'Course partners', exact: true })).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/courses/${lecturerOffering.id}/integrations$`));
});
