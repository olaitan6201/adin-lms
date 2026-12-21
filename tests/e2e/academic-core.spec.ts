import { expect, test, type Locator, type Page, type TestInfo } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { academicPathwayFixture } from './academic-core-pathway-fixture';

const workspace = '/admin/academic-core';
const catalogueSection = 'Course catalogue';
const curriculumSection = 'Curriculum versions';

async function exportCatalogue(page: Page, info: TestInfo) {
    const downloading = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Export curriculum', exact: true }).click();
    const file = await downloading;
    const path = info.outputPath(file.suggestedFilename());
    await file.saveAs(path);
    const lines = (await readFile(path, 'utf8')).trim().split(/\r?\n/);

    return { filename: file.suggestedFilename(), lines };
}

/**
 * Opens the catalogue's facet panel. An applied visit leaves it open, so a blind click would close it, and the name
 * is exact because the open panel carries its own "Apply filters" button.
 */
async function openFilters(catalogue: Locator) {
    const toggle = catalogue.getByRole('button', { name: 'Filters', exact: true });
    if ((await toggle.getAttribute('aria-expanded')) === 'true') {
        return;
    }

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
}

function sectionPattern(label: string) {
    return new RegExp(`^${label} \\d+$`);
}

async function showSection(page: Page, label: string) {
    const pattern = sectionPattern(label);
    const tab = page.getByRole('tab', { name: pattern });
    await tab.click();
    await expect(tab).toHaveAttribute('data-state', 'active');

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

    const unfiltered = await exportCatalogue(page, info);
    expect(unfiltered.filename).toBe('curriculum-catalogue.csv');
    expect(unfiltered.lines[0]).toBe('Code,Title,Units,Level,Semester,Type,Prerequisite,State');
    expect(unfiltered.lines.some((line) => line.startsWith(`${course},`))).toBe(true);
    expect(unfiltered.lines.some((line) => line.startsWith('QA-SORT-22,'))).toBe(true);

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
    await catalogue.getByRole('link', { name: 'Open QA-SORT-22', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('No course revision recorded.');
    await page.getByRole('dialog').getByRole('button', { name: 'Close', exact: true }).click();
    await catalogue.getByRole('link', { name: 'Go to previous page' }).click();
    await expect(catalogue.getByRole('row').filter({ hasText: course })).toBeVisible();

    await openFilters(catalogue);
    await catalogue.getByRole('textbox', { name: 'Search courses' }).fill(course);
    await catalogue.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(new RegExp(`q=${course}`));
    await expect(catalogue.getByRole('row').filter({ hasText: course })).toBeVisible();
    await expect(catalogue.getByText('1 course', { exact: true })).toBeVisible();
    await expect(catalogue.getByRole('row').filter({ hasText: 'QA-SORT-22' })).toHaveCount(0);

    const filtered = await exportCatalogue(page, info);
    expect(filtered.lines[0]).toBe('Code,Title,Units,Level,Semester,Type,Prerequisite,State');
    expect(filtered.lines).toHaveLength(2);
    expect(filtered.lines[1].startsWith(`${course},`)).toBe(true);
    expect(filtered.lines.some((line) => line.startsWith('QA-SORT-22,'))).toBe(false);

    await page.screenshot({ path: info.outputPath('academic-core-catalogue-filters.png'), animations: 'disabled' });

    await openFilters(catalogue);
    await catalogue.getByRole('link', { name: 'Clear' }).click();
    await expect(page).not.toHaveURL(/q=/);
    await expect(catalogue.getByRole('row').filter({ hasText: course })).toBeVisible();
    await expect(catalogue.getByRole('row').filter({ hasText: 'QA-SORT-22' })).toHaveCount(0);

    const versions = await showSection(page, curriculumSection);
    const versionRow = versions.getByRole('row').filter({ hasText: `CORE-${suffix}` })
        .filter({ has: page.getByText('v1', { exact: true }) });
    await expect(versionRow).toContainText(`Core test programme ${suffix}`);
    await expect(versionRow).toContainText(`Core test specialization ${suffix}`);
    await expect(versionRow).toContainText(`Core test level ${suffix}`);
    await expect(versionRow).toContainText('3.25');
    await expect(versionRow).toContainText('v1');
    await expect(versionRow).toContainText('Approved');
    await expect(versions.getByRole('columnheader', { name: 'Levels' })).toBeVisible();
    await expect(versions.getByRole('columnheader', { name: 'Units' })).toBeVisible();

    await versionRow.getByRole('link', { name: `Open Core test programme ${suffix} version 1` }).click();
    const versionDrawer = page.getByRole('dialog', {
        name: `Core test programme ${suffix} · Core test specialization ${suffix}`,
    });
    await expect(versionDrawer).toBeVisible();
    await expect(versionDrawer).toContainText('Assigned courses (1)');
    await expect(versionDrawer).toContainText(course);
    await expect(versionDrawer).toContainText(`Core test level ${suffix}`);
    await page.screenshot({ path: info.outputPath('academic-core-version-drawer.png'), animations: 'disabled' });
    await versionDrawer.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(versionDrawer).toHaveCount(0);

    const other = suffix === 'desktop' ? 'phone' : 'desktop';

    await versions.getByRole('combobox', { name: 'Programme', exact: true }).fill(`Core test programme ${suffix}`);
    await page.getByRole('option', { name: new RegExp(`^Core test programme ${suffix}`) }).click();
    await expect(versions.getByRole('row').filter({ hasText: `CORE-${other}` })).toHaveCount(0);
    await versions.getByRole('button', { name: 'Clear filters' }).click();
    await expect(versions.getByRole('row').filter({ hasText: `CORE-${other}` })
        .filter({ has: page.getByText('v1', { exact: true }) })).toBeVisible();

    await versions.getByRole('combobox', { name: 'Level', exact: true }).selectOption(`Core test level ${suffix}`);
    await expect(versions.getByRole('row').filter({ hasText: `CORE-${other}` })).toHaveCount(0);
    await versions.getByRole('button', { name: 'Clear filters' }).click();
    await expect(versions.getByRole('row').filter({ hasText: `CORE-${other}` })
        .filter({ has: page.getByText('v1', { exact: true }) })).toBeVisible();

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
