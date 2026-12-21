import { expect, type Page } from '@playwright/test';
import type { PathwayFixture } from './academic-core-pathway-fixture';
import { count, one } from './write-flow-db';

export async function approvePathway(page: Page, fixture: PathwayFixture, role: string): Promise<void> {
    const planUrl = `/admin/academic-core?section=versions&version=${fixture.version}`;
    const actor = one('select id from users where email = ?', `${role}@demo.example.test`)!;
    const officer = one('select full_name from users where id = ?', actor)!;
    await page.goto(planUrl);
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Record review', exact: true }).press('Enter');
    await expect(dialog.getByRole('group', { name: 'Check your entries' })).toBeVisible();
    await expect(dialog.getByText('Approve every exact assigned course revision before reviewing or approving this version.')).toBeVisible();
    expect(one('select status from curricula where id = ?', fixture.version)).toBe('draft');
    await dialog.getByRole('link', { name: `${fixture.draftTitle} · r1`, exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`revision=${fixture.revision}`));
    await expect(dialog).toContainText(fixture.draftTitle);
    await expect(dialog).not.toContainText('Later unreviewed definition');
    await expect(dialog).toContainText('Explain the first principle');
    await expect(dialog.getByRole('textbox', { name: 'Level', exact: true })).not.toHaveValue('Not placed');
    await dialog.getByRole('button', { name: 'Record review', exact: true }).press('Enter');
    await expect(dialog.getByRole('button', { name: 'Approve version', exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Approve version', exact: true }).press('Enter');
    await expect(dialog.getByText(/Revision \d+ · Approved ·/)).toBeVisible();
    await expect(dialog.getByText(`by ${officer}`)).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Approve version', exact: true })).toHaveCount(0);
    expect(one('select approved_by from course_revisions where id = ?', fixture.revision)).toBe(actor);
    expect(one('select approved_at from course_revisions where id = ?', fixture.revision)).not.toBeNull();
    await page.goto(planUrl);
    await dialog.getByRole('button', { name: 'Record review', exact: true }).press('Enter');
    await expect(dialog.getByRole('button', { name: 'Approve version', exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Approve version', exact: true }).press('Enter');
    await expect(dialog.getByRole('textbox', { name: 'Approved by', exact: true })).toHaveValue(officer);
    await expect(dialog.getByRole('button', { name: 'Approve version', exact: true })).toHaveCount(0);
    expect(one('select status from curricula where id = ?', fixture.version)).toBe('approved');
    expect(one('select approved_by from curricula where id = ?', fixture.version)).toBe(actor);
    expect(one('select approved_at from curricula where id = ?', fixture.version)).not.toBeNull();
    await page.reload();
    await expect(dialog.getByRole('textbox', { name: 'Approved by', exact: true })).toHaveValue(officer);
    expect(count('select count(*) from audit_logs where subject_key = ? and action = ?',
        `curricula:${fixture.version}`, 'curriculum.pathway.approved')).toBe(1);
    expect(count('select count(*) from audit_logs where subject_key = ? and action = ?',
        `course_revisions:${fixture.revision}`, 'course_revision.approved')).toBe(1);
    expect(one('select status from course_revisions where course_id = ? and revision_number = 2', fixture.course)).toBe('draft');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}
