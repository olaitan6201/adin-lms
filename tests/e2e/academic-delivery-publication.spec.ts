import { expect, test, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { academicPathwayFixture } from './academic-core-pathway-fixture';
import { loginAs } from './officer-login';
import { count, dbDo, one } from './write-flow-db';

test.describe.configure({ timeout: 90_000 });

async function readDesk(page: Page, path: string, heading: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { name: heading, exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

function registerCard(page: Page) {
    return page.locator('section.card')
        .filter({ has: page.getByRole('heading', { name: 'Course offerings', exact: true }) });
}

test('an approved pathway reaches publication and exact-revision delivery confirmation', async ({ page }, info) => {
    const { revisionTitle } = academicPathwayFixture(info.project.name);
    const entry = one(`select cc.id from curriculum_courses cc join course_revisions r
        on r.id = cc.course_revision_id where r.title = ?`, revisionTitle)!;
    const revision = one('select course_revision_id from curriculum_courses where id = ?', entry)!;
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    let offering: string | null = null;

    try {
        await loginAs(page, `structure-${info.project.name}`);
        await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
        await readDesk(page, '/admin/delivery', 'Course delivery');
        await page.getByRole('button', { name: 'New offering', exact: true }).first().click();
        const panel = page.getByRole('dialog');
        const course = panel.getByRole('combobox', { name: /curriculum course/i });
        await course.fill(revisionTitle);
        await expect(panel.getByRole('option', { name: new RegExp(revisionTitle) })).toBeVisible();
        await course.press('ArrowDown');
        await course.press('Enter');
        await panel.getByLabel(/Semester/).selectOption({ label: '2026/2027: semester 1' });
        await panel.getByLabel(/Delivery mode/).selectOption({ label: 'Online' });
        await panel.getByRole('button', { name: 'Register offering' }).click();
        await expect(panel).toBeHidden();
        const receipt = page.getByText(/ is registered as a draft offering\./).first();
        await expect(receipt).toBeVisible();
        const reference = (await receipt.innerText()).split(' ')[0];
        offering = one('select id from offerings where external_offering_id = ?', reference);
        expect(offering).not.toBeNull();
        expect(one('select curriculum_course_id from offerings where id = ?', offering)).toBe(entry);

        await page.getByLabel('Search offerings').fill(reference);
        await page.getByLabel('Search offerings').press('Enter');
        const row = registerCard(page).locator('tbody').getByRole('row');
        await expect(row).toHaveCount(1);
        await expect(row.getByText(revisionTitle, { exact: true })).toBeVisible();
        await row.getByRole('button', { name: 'Actions', exact: true }).click();
        await page.getByRole('menuitem', { name: 'Publish', exact: true }).click();
        await panel.getByRole('button', { name: 'Publish offering', exact: true }).click();
        await expect(panel.getByRole('alert')).toContainText('assign a lecturer');
        expect(one('select status from offerings where id = ?', offering)).toBe('draft');
        await panel.getByRole('button', { name: 'Cancel', exact: true }).click();
        dbDo(`insert into teaching_allocations (id, lecturer_id, offering_id)
            select ?, lecturer_id, ? from teaching_allocations limit 1`, randomUUID(), offering);

        await row.getByRole('button', { name: 'Actions', exact: true }).click();
        await page.getByRole('menuitem', { name: 'Publish', exact: true }).click();
        await panel.getByRole('button', { name: 'Publish offering', exact: true }).click();
        await expect(panel).toBeHidden();
        expect(one('select taught_course_revision_id from offerings where id = ?', offering)).toBe(revision);
        expect(count('select count(*) from audit_logs where subject_key = ? and action = ?',
            `offerings:${offering}`, 'delivery.offering.published')).toBe(1);
        await page.getByLabel('Search offerings').fill(reference);
        await page.getByLabel('Search offerings').press('Enter');
        await expect(row).toHaveCount(1);
        await expect(row.getByText('Published', { exact: true })).toBeVisible();

        await readDesk(page, `/admin/delivery-links/${offering}`, 'Delivery links');
        await page.getByLabel(/Approved curriculum requirement/).selectOption(entry);
        const note = `Approved pathway ${info.project.name} teaching record`;
        await page.getByLabel(/Teaching record reference/).fill(note);
        await page.getByRole('button', { name: 'Confirm delivery link', exact: true }).press('Enter');
        await expect(page.getByText('All matching approved requirements are linked.')).toBeVisible();
        await expect(page.getByText(note, { exact: false })).toBeVisible();
        await page.reload();
        await expect(page.getByText('All matching approved requirements are linked.')).toBeVisible();
        expect(count(`select count(*) from offering_curriculum_courses
            where offering_id = ? and curriculum_course_id = ? and confirmation_note = ?`, offering, entry, note)).toBe(1);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(errors).toEqual([]);
        await page.screenshot({ path: info.outputPath('approved-pathway-delivery.png'), fullPage: true });
    } finally {
        if (offering !== null) {
            dbDo('delete from offering_curriculum_courses where offering_id = ?', offering);
            dbDo('delete from teaching_allocations where offering_id = ?', offering);
            dbDo('delete from audit_logs where subject_key = ?', `offerings:${offering}`);
            dbDo('delete from offerings where id = ?', offering);
        }
    }
});
