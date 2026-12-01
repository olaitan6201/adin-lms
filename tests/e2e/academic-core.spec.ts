import { expect, test, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { academicPathwayFixture } from './academic-core-pathway-fixture';

const workspace = '/admin/academic-core';
const catalogueSection = 'Course catalogue';
const curriculumSection = 'Curriculum versions';

function sectionPattern(label: string) {
    return new RegExp(`^${label} \\d+$`);
}

async function showSection(page: Page, label: string) {
    const pattern = sectionPattern(label);
    await page.getByRole('tab', { name: pattern }).click();

    return page.getByRole('tabpanel', { name: pattern });
}

async function signIn(page: Page, suffix: string) {
    const role = `academic-core-${suffix}`;
    await page.goto(workspace);
    await expect(page).toHaveURL(/\/login$/);
    await page.locator('[name=email]').fill(`${role}@demo.example.test`);
    await page.locator('[name=password]').fill('password');
    await page.getByRole('button', { name: /sign in/i }).click();
    const code = execFileSync('php', [
        '-r',
        'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(file_get_contents($argv[1]));',
        join(process.env.PORTAL_E2E_RUN!, `${role}.factor`),
    ], { encoding: 'utf8' });
    await page.getByLabel('Authenticator code').fill(code);
    await page.getByRole('button', { name: /verify code/i }).click();
    await expect(page).toHaveURL(/\/admin\/overview$/);
}

test('reads the catalogue, its second page and a programme version', async ({ page }, info) => {
    test.setTimeout(105_000);
    const suffix = info.project.name;
    await signIn(page, suffix);
    const fixture = academicPathwayFixture(suffix);
    const course = `QA-REV-${suffix}`;

    await page.goto(workspace);
    await expect(page.getByRole('heading', { name: 'Curriculum catalogue', exact: true, level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Add course', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'New curriculum version', exact: true })).toHaveCount(0);

    const downloading = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Export curriculum', exact: true }).click();
    const file = await downloading;
    expect(file.suggestedFilename()).toBe('curriculum-catalogue.csv');
    const path = info.outputPath(file.suggestedFilename());
    await file.saveAs(path);
    const lines = (await readFile(path, 'utf8')).split(/\r?\n/);
    expect(lines[0]).toBe('Code,Title,Units,Level,Semester,Type,Prerequisite,State');
    expect(lines.some((line) => line.startsWith(`${course},`))).toBe(true);
    expect(lines.some((line) => line.startsWith('QA-SORT-22,'))).toBe(true);

    const catalogue = await showSection(page, catalogueSection);
    const courseRow = catalogue.getByRole('row').filter({ hasText: course });
    await expect(courseRow).toContainText(fixture.revisionTitle);
    await expect(courseRow).toContainText('3.25');
    await expect(courseRow).toContainText('Compulsory');
    await expect(courseRow).toContainText('Approved');
    await expect(catalogue.getByRole('button', { name: 'Save course', exact: true })).toHaveCount(0);

    await catalogue.getByRole('link', { name: `Open ${course}` }).click();
    const drawer = page.getByRole('dialog', { name: `${course} · ${fixture.revisionTitle}` });
    await expect(drawer).toContainText('3.25 credit units');
    await expect(drawer.getByRole('button', { name: 'Save course', exact: true })).toHaveCount(0);
    await drawer.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(drawer).toHaveCount(0);

    await catalogue.getByRole('link', { name: 'Go to next page' }).click();
    await expect(page).toHaveURL(/course_page=2/);
    await expect(catalogue.getByRole('row').filter({ hasText: 'QA-SORT-22' })).toBeVisible();
    await expect(catalogue.getByRole('row').filter({ hasText: course })).toHaveCount(0);
    await catalogue.getByRole('link', { name: 'Go to previous page' }).click();
    await expect(catalogue.getByRole('row').filter({ hasText: course })).toBeVisible();

    const versions = await showSection(page, curriculumSection);
    const versionRow = versions.getByRole('row').filter({ hasText: `CORE-${suffix}` });
    await expect(versionRow).toContainText(`Core test programme ${suffix}`);
    await expect(versionRow).toContainText(`Core test level ${suffix}`);
    await expect(versionRow).toContainText('3.25');
    await expect(versionRow).toContainText('v1 approved');
    await expect(versions.getByText('Programme version detail')).toHaveCount(0);
    await expect(versions.getByText('Cohorts and adoption')).toHaveCount(0);
    await expect(versions.getByText('Choose a curriculum version')).toHaveCount(0);
    await expect(versions.getByRole('table', { name: 'Curriculum courses' })).toHaveCount(0);
    await expect(versions.getByRole('table', { name: 'Adoption history' })).toHaveCount(0);
    await expect(versions.getByRole('button', { name: 'Add assignment', exact: true })).toHaveCount(0);
    await expect(versions.getByRole('button', { name: 'Approve curriculum', exact: true })).toHaveCount(0);
    await expect(versions.getByRole('button', { name: 'Record adoption', exact: true })).toHaveCount(0);

    await expect(versions.getByRole('button', { name: 'Map outcomes', exact: true })).toHaveCount(0);
    await expect(page.getByRole('tab', { name: 'Outcome mapping', exact: true })).toHaveCount(0);

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(
        page.viewportSize()!.width,
    );
    await page.screenshot({ path: info.outputPath('academic-core-readonly.png'), animations: 'disabled' });
});
