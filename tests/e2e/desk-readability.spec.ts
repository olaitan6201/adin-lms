import { expect, test, type Page } from '@playwright/test';
import { measureCrush, measureOffscreen, measureTargets, verifyReadableDesks } from './desk-readability';
import { loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';
import { DEMO_COURSE_CODE, demoOfferingId, one } from './write-flow-db';

// The flagged widths are phone widths, so the other projects would only repeat the same measures.
test.describe.configure({ timeout: 240_000 });

/** Each test holds one identity: a sign-in form is never served to a context the app already knows. */
async function openOffice(page: Page, project: string) {
    await loginAs(page, `structure-${project}`);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

async function openLecturer(page: Page) {
    await loginAs(page, 'lecturer');
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);
}

/** The record ids come from the run's own database, so a desk is reached the way a person reaches it. */
function record() {
    return {
        course: one('select id from courses where code = ?', DEMO_COURSE_CODE)!,
        offering: demoOfferingId(),
        student: one("select s.id from students s join users u on u.id = s.user_id where u.email = 'ada@demo.example.test'")!,
    };
}

/** Opens a desk and refuses to measure a page the server would not have shown its owner. */
async function openDesk(page: Page, path: string) {
    await page.goto(path);
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await expect(page.getByRole('heading', { level: 1 }), `${path} refused the signed-in role`).not.toHaveText('This action is restricted');
}

test('the office desks keep their titles readable at phone width', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'measured through the phone project');
    const { course, offering, student } = record();
    await openOffice(page, info.project.name);

    for (const path of [
        '/admin/assignments',
        '/admin/cbt',
        `/admin/classroom/${offering}`,
        '/admin/communication',
        `/admin/course/${course}`,
        '/admin/uploads',
        '/admin/people',
        '/staff',
        `/students/${student}/history`,
    ]) {
        await openDesk(page, path);
        await verifyReadableDesks(page, path);
    }
});

test('the lecturer desks keep their titles readable at phone width', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'measured through the phone project');
    const { offering } = record();
    await openLecturer(page);

    for (const path of [
        '/lecturer/cbt',
        `/lecturer/attendance/${offering}`,
        `/lecturer/classroom/${offering}`,
        `/lecturer/courses/${offering}/assignments`,
        `/courses/${offering}/learning/classes`,
        `/courses/${offering}/integrations`,
    ]) {
        await openDesk(page, path);
        await verifyReadableDesks(page, path);
    }
});

test('the sign-in history desk stays readable at phone width', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'measured through the phone project');
    await loginAs(page, `privacy-${info.project.name}`);
    await expect(page).not.toHaveURL(/\/login|\/security\/challenge$/);

    await openDesk(page, '/security/login-events');
    await verifyReadableDesks(page, '/security/login-events');
});

test('the measure reports a title a control squeezes beside it', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'one width proves the measure bites');
    await page.setContent(`<div id="portal-content" style="display:flex;gap:8px;width:390px">
        <div style="min-width:0"><h2>Course delivery plan for the first semester</h2></div>
        <button type="button" style="flex:none;width:210px">Publish</button>
    </div>`);
    const crushed = await measureCrush(page);
    expect(crushed).toHaveLength(1);
    expect(crushed[0].text).toContain('Course delivery plan');
});

test('the measure reports a control no shelf can bring back', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'one width proves the measure bites');
    await page.setContent(`<div id="portal-content" style="width:390px;position:relative">
        <button type="button" style="position:absolute;left:-200px;top:20px;width:120px">Withdraw access</button>
        <button type="button" style="position:absolute;left:700px;top:20px;width:120px">Lost control</button>
        <div style="position:absolute;left:0;top:120px;width:180px;overflow-x:auto">
            <div style="width:700px"><button type="button" style="width:120px;float:right">Shelf control</button></div>
        </div>
    </div>`);
    const stray = await measureOffscreen(page);
    expect(stray.map((row) => row.label)).toEqual(['Withdraw access', 'Lost control']);
});

test('the measure reports a small target only when nothing clears its aim', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'one width proves the measure bites');
    await page.setContent(`<div id="portal-content" style="width:390px">
        <a href="/one" style="display:block;width:90px;height:16px">Refuse</a>
        <a href="/two" style="display:block;width:90px;height:16px;margin-top:2px">Restore</a>
    </div>`);
    expect((await measureTargets(page)).map((row) => row.label)).toEqual(['Refuse', 'Restore']);
    await page.setContent(`<div id="portal-content" style="width:390px">
        <a href="/one" style="display:block;width:90px;height:16px">Refuse</a>
        <a href="/two" style="display:block;width:90px;height:16px;margin-top:14px">Restore</a>
    </div>`);
    expect(await measureTargets(page)).toHaveLength(0);
});

test('the learner course list keeps its titles readable at phone width', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'measured through the phone project');
    await loginWithPassword(page, 'ada');
    await expect(page).toHaveURL(/\/student\/overview$/);
    await page.goto('/student/courses');
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await verifyReadableDesks(page, '/student/courses');
    await page.goto(`/student/courses/${record().offering}`);
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    await verifyReadableDesks(page, '/student/courses/:offering');
});
