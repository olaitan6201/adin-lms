import { attendanceAuditRows, attendanceRows, dbDo, dropClass, one, sessionCode } from './write-flow-db';
import { loginAs } from './officer-login';
import { record } from './write-flow-http';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { randomUUID } from 'node:crypto';

test.describe.configure({ timeout: 300_000 });

const REFUSED = 'That code does not open one of your classes right now. Check it with your lecturer.';

/** The workspace fixture learner is enrolled in one offering no other spec writes classes into. */
function fixture(project: string) {
    const email = `workspace-learner-${project}@demo.example.test`;
    const offering = one('select id from offerings where external_offering_id = ?', `Z-CSC101-workspace-${project}`);
    const learner = one('select u.id from users u join students s on s.user_id = u.id where u.email = ?', email);
    if (offering === null || learner === null) {
        throw new Error(`Fixture gap: workspace-learner-${project} or its offering is missing.`);
    }

    return { email, offering, learner };
}

/** A class running at this minute: it started two hours ago and ends in one, so its code is spendable. */
function liveClass(offering: string): string {
    const id = randomUUID();
    dbDo(
        `insert into classes (id, offering_id, title, status, starts_at, ends_at)
         values (?,?,?,'scheduled',datetime('now','-2 hours'),datetime('now','+1 hour'))`,
        id,
        offering,
        `E2E check-in ${id.slice(0, 8)}`,
    );

    return id;
}

async function learnerDesk(page: Page, email: string): Promise<Page> {
    await page.goto('/login');
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill('password');
    await page.locator('button[type=submit]').press('Enter');
    await page.waitForURL(/\/student\/overview$/, { timeout: 30_000 });
    await page.goto('/student/check-in');
    await expect(page.getByRole('heading', { name: 'Check in to class', exact: true })).toBeVisible();

    return page;
}

/** The officer issues the code from the register, which is how a learner comes to have one to type. */
async function issueCode(browser: Browser, project: string, session: string): Promise<string> {
    const context = await browser.newContext();
    const officer: Page = await context.newPage();
    try {
        await loginAs(officer, `exam-office-${project}`);
        await officer.goto(`/admin/attendance/${session}/register`);
        await officer.getByRole('button', { name: 'Issue code' }).press('Enter');
        await expect(officer.getByRole('status').filter({ hasText: 'Session code issued.' })).toBeVisible({ timeout: 20_000 });
    } finally {
        await context.close();
    }

    const code = sessionCode(session);
    expect(code, 'the officer must leave a code the learner can read out').toBeTruthy();

    return code!;
}

test('check-in desk: a live class appears once its code exists, and the code is never sent to the learner', async ({ page, browser }, info) => {
    const account = fixture(info.project.name);
    const session = liveClass(account.offering);
    const title = `E2E check-in ${session.slice(0, 8)}`;
    try {
        await learnerDesk(page, account.email);
        await expect(page.getByText('Nothing open at this minute')).toBeVisible();

        const code = await issueCode(browser, info.project.name, session);
        await page.reload();
        const row = page.getByRole('listitem').filter({ hasText: title });
        await expect(row.getByText(/Code closes in \d+ min/)).toBeVisible();
        expect(await page.content(), 'the desk must not hand the shared secret to the learner page').not.toContain(code);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'the desk fits the viewport').toBe(true);

        if (info.project.name === 'phone') {
            await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
        }
        await expect(page.getByRole('link', { name: 'Check in', exact: true })).toBeVisible();
        record(`check-in-desk | ${info.project.name} | listed=${`${code.slice(0, 9)}***`} hidden=true`);
    } finally {
        dropClass(session);
    }
});

test('check-in desk: the code read out in class marks that learner present and cannot be spent twice', async ({ page, browser }, info) => {
    const account = fixture(info.project.name);
    const session = liveClass(account.offering);
    const title = `E2E check-in ${session.slice(0, 8)}`;
    try {
        const code = await issueCode(browser, info.project.name, session);
        await learnerDesk(page, account.email);
        await page.locator('[name=code]').fill(`  ${code.toLowerCase()}  `);
        await page.getByRole('button', { name: 'Check in' }).press('Enter');
        await expect(page.getByRole('status').filter({ hasText: 'You are marked present' })).toBeVisible({ timeout: 20_000 });

        const marks = attendanceRows(session);
        expect(marks).toHaveLength(1);
        expect(marks[0]).toMatchObject({ user_id: account.learner, status: 'present', method: 'check_in', recorded_by: account.learner });
        expect(attendanceAuditRows(session)).toEqual([
            {
                actor_id: account.learner,
                action: 'attendance.recorded',
                after: 'present',
                before: null,
                reason: null,
                method: 'check_in',
            },
        ]);
        record(`check-in-redeem | typed lowercase padded | rows=${marks.length} method=${marks[0].method}`);

        await page.reload();
        await expect(page.getByRole('listitem').filter({ hasText: title }).getByText('Already marked present')).toBeVisible();
        await page.locator('[name=code]').fill(code);
        await page.getByRole('button', { name: 'Check in' }).press('Enter');
        await expect(page.getByText('You are already marked present for this class. Ask your lecturer to correct it.')).toBeVisible();
        expect(attendanceRows(session), 'a second check-in must not rewrite the register').toHaveLength(1);
    } finally {
        dropClass(session);
    }
});

test('check-in desk: a mistyped or invented code is refused and leaves no mark', async ({ page, browser }, info) => {
    const account = fixture(info.project.name);
    const session = liveClass(account.offering);
    try {
        await issueCode(browser, info.project.name, session);
        await learnerDesk(page, account.email);
        await page.locator('[name=code]').fill('DEMOCS101-QQ7QQ7');
        await page.getByRole('button', { name: 'Check in' }).press('Enter');
        await expect(page.getByText(REFUSED)).toBeVisible();
        expect(attendanceRows(session)).toHaveLength(0);

        await page.locator('[name=code]').fill('not a code');
        await page.getByRole('button', { name: 'Check in' }).press('Enter');
        await expect(page.getByText('Enter the session code as read out, for example CSC101-A1B2C3.')).toBeVisible();
        expect(attendanceRows(session), 'a rejected code must not be redeemed against any class').toHaveLength(0);
        expect(await page.locator('[name=code]').inputValue(), 'a refused code must not stay in the field').toBe('');
    } finally {
        dropClass(session);
    }
});
