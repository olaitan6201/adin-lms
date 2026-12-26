import { expect, test, type Page } from '@playwright/test';
import { loginWithPassword } from './exam-fixture';
import { loginAs } from './officer-login';
import { demoOfferingId } from './write-flow-db';

/**
 * The chunk rolldown emits for the shared rich text editor, named after its module.
 *
 * The two tests below read as a pair: the authoring desk must match, so a rename that stops the pattern
 * matching anything cannot leave the learner rule passing by accident.
 */
const EDITOR_CHUNK = /RichTextField/;

test.describe.configure({ timeout: 240_000 });

/** Watches every script the page asks for, including the ones a module graph pulls in behind the scenes. */
function scripts(page: Page): () => string[] {
    const seen = new Set<string>();
    page.on('request', (request) => {
        if (request.url().endsWith('.js')) {
            seen.add(request.url().split('/').pop()!);
        }
    });

    return () => [...seen];
}

test('a learner never downloads the authoring editor', async ({ page }) => {
    const fetched = scripts(page);
    await loginWithPassword(page, 'ada');
    await expect(page).toHaveURL(/\/student\/overview$/);

    for (const path of ['/student/courses', `/student/courses/${demoOfferingId()}`]) {
        await page.goto(path);
        await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });
    }

    expect(fetched().filter((file) => EDITOR_CHUNK.test(file))).toEqual([]);
});

test('the assignment desk still carries the editor the author writes with', async ({ page }, info) => {
    const fetched = scripts(page);
    await loginAs(page, `structure-${info.project.name}`);
    await page.goto('/admin/assignments');
    await page.getByRole('heading', { level: 1 }).first().waitFor({ timeout: 20_000 });

    expect(fetched().some((file) => EDITOR_CHUNK.test(file)), `the desk loaded ${fetched().length} scripts, none of them the editor`).toBe(true);
});
