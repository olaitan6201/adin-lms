import { expect, test, type Page } from '@playwright/test';
import { createHash, randomUUID } from 'node:crypto';
import { unlinkSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { examDatabase, loginWithPassword } from './exam-fixture';

async function fileReply(page: Page, url: string): Promise<{ status: number; body: string }> {
    return page.evaluate(async (path) => {
        try {
            const response = await fetch(path, { cache: 'no-store' });
            return { status: response.status, body: await response.text() };
        } catch {
            return { status: 0, body: '' };
        }
    }, url);
}

async function signOut(page: Page, phone: boolean): Promise<void> {
    if (phone) {
        await page.getByRole('button', { name: 'Menu', exact: true }).press('Enter');
    }
    await page.getByRole('button', { name: 'Sign out of this session' }).press('Enter');
    await expect(page).toHaveURL(/\/login$/);
}

test('retained files follow the signed-in account and never override live refusal', async ({ page, context }, info) => {
    test.setTimeout(90_000);
    const db = examDatabase();
    const login = `workspace-learner-${info.project.name}`;
    const version = db.prepare(`SELECT v.id, v.file_id, e.id AS enrolment FROM material_versions v
        JOIN learning_materials m ON m.id=v.material_id JOIN modules l ON l.id=m.module_id
        JOIN enrolments e ON e.offering_id=l.offering_id JOIN students s ON s.id=e.student_id
        JOIN users u ON u.id=s.user_id WHERE u.email=?`).get(`${login}@demo.example.test`)!;
    const id = randomUUID();
    const body = `Private reading for ${info.project.name}`;
    const key = `learning/${id}`;
    const path = join('storage/app/private', key);
    writeFileSync(path, body, { mode: 0o600, flag: 'wx' });
    db.prepare(`INSERT INTO files (id,object_key,filename,media_type,size_bytes,checksum,validation_status)
        VALUES (?,?,?,'text/plain',?,?,'validated')`).run(
        id, key, 'offline-reading.txt', Buffer.byteLength(body), createHash('sha256').update(body).digest('hex'),
    );
    db.prepare('UPDATE material_versions SET file_id=? WHERE id=?').run(id, version.id);
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await loginWithPassword(page, login);
        await expect(page).toHaveURL(/\/student\/overview$/);
        await page.goto('/student/downloads');
        await expect.poll(() => page.evaluate(() => navigator.serviceWorker.controller !== null)).toBe(true);
        await expect(page.getByRole('heading', { name: 'Offline downloads', exact: true })).toBeVisible();
        const download = page.getByRole('link', { name: /^Download offline-reading.txt/ });
        const url = (await download.getAttribute('href'))!;
        await page.getByRole('button', { name: 'Save offline-reading.txt on this device for offline use' }).click();
        await expect(page.getByRole('table', { name: 'Copies kept on this device' })).toContainText('offline-reading.txt');
        await context.setOffline(true);
        expect(await fileReply(page, url)).toEqual({ status: 200, body });
        await context.setOffline(false);
        await signOut(page, info.project.name === 'phone');
        await context.setOffline(true);
        expect((await fileReply(page, url)).status).toBe(0);
        await context.setOffline(false);
        await loginWithPassword(page, `exam-learner-${info.project.name}`);
        await expect(page).toHaveURL(/\/student\/overview$/);
        await page.goto('/student/downloads');
        await expect(page.getByText('Nothing saved on this device yet', { exact: true })).toBeVisible();
        await context.setOffline(true);
        expect((await fileReply(page, url)).status).toBe(0);
        await context.setOffline(false);
        await signOut(page, info.project.name === 'phone');
        await loginWithPassword(page, login);
        await expect(page).toHaveURL(/\/student\/overview$/);
        await page.goto('/student/downloads');
        await expect(page.getByRole('table', { name: 'Copies kept on this device' })).toContainText('offline-reading.txt');
        await context.clearCookies();
        expect(await page.evaluate(async (path) => (await fetch(path, { cache: 'no-store' })).redirected, url)).toBe(true);
        await expect(page.getByRole('table', { name: 'Copies kept on this device' })).toHaveCount(0);
        await context.setOffline(true);
        expect((await fileReply(page, url)).status).toBe(0);
        await context.setOffline(false);
        const recovery = page.waitForResponse(response =>
            response.request().method() === 'POST' && response.url().endsWith('/login'));
        await loginWithPassword(page, login);
        const signedIn = await recovery;
        expect(signedIn.status()).toBe(302);
        expect(new URL(signedIn.headers().location, page.url()).href).toBe(new URL(url, page.url()).href);
        await page.goto('/student/downloads');
        await expect(page.getByRole('table', { name: 'Copies kept on this device' })).toContainText('offline-reading.txt');
        db.prepare("UPDATE enrolments SET status='withdrawn' WHERE id=?").run(version.enrolment);
        expect((await fileReply(page, url)).status).toBe(404);
        await expect(page.getByRole('table', { name: 'Copies kept on this device' })).toHaveCount(0);
        await context.setOffline(true);
        expect((await fileReply(page, url)).status).toBe(0);
        await context.setOffline(false);
        expect(errors).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.screenshot({ path: info.outputPath('offline-account-boundary.png'), fullPage: true });
    } finally {
        await context.setOffline(false);
        db.prepare("UPDATE enrolments SET status='registered' WHERE id=?").run(version.enrolment);
        db.prepare('UPDATE material_versions SET file_id=? WHERE id=?').run(version.file_id, version.id);
        db.prepare('DELETE FROM files WHERE id=?').run(id);
        db.close();
        unlinkSync(path);
    }
});
