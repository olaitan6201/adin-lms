import { expect, test } from '@playwright/test';
import { ScreenReaderRecording } from './screen-reader-recorder';
import { clearDemoLessonProgress } from './write-flow-db';

// The journey walks a whole study session one key at a time, which outlasts the default budget.
test.describe.configure({ timeout: 180_000 });

const deskHeadings = ['Continue learning', 'My study desk', 'Assignments', 'Offline downloads'];

/** The learner shell's own skip target, which is where a keyboard-only visit is meant to land. */
async function pressSkip(page: import('@playwright/test').Page) {
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Skip to content' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('#portal-content')).toBeFocused();
}

/** Opens the palette and moves through it the way a screen-reader user does: keys, never a pointer. */
async function searchByKeyboard(page: import('@playwright/test').Page, words: string) {
    await page.keyboard.press('Control+k');
    // The dialog itself is named "Search screens" as well, so the field has to be addressed by its role.
    const field = page.getByRole('textbox', { name: 'Search screens' });
    await expect(field).toBeFocused();
    await field.fill(words);
}

test('a learner navigates, searches, submits and recovers without a pointer', async ({ page }, info) => {
    await page.goto('/login');
    const recording = await ScreenReaderRecording.begin(page, info.project.name, 'screen-reader-journey');
    // The rail is a `lg:` layout (1024 px), so anything narrower — phone and tablet — reaches it through the Menu sheet.
    const drawer = info.project.name !== 'desktop';
    const steps: string[] = [];
    const note = async (label: string, floor = 7) => {
        const spoken = await recording.record(page, label);
        expect(spoken.spoken.length, `${label} recorded nothing a reader could speak`).toBeGreaterThan(floor);
        steps.push(label);

        return spoken;
    };
    // A modal dialog makes the rest of the page inert, so inside the palette the reader has only the dialog,
    // its field, its close control and the matches to speak — which is the whole point of the step.
    const notePalette = (label: string) => note(label, 3);

    await page.goto('/login');
    const refused = await note('sign-in refused');
    expect(refused.spoken.some((line) => line.includes('textbox "Email'))).toBe(true);
    const identifier = page.getByLabel('Email, matric number or staff ID');
    const password = page.getByRole('textbox', { name: 'Password', exact: true });
    await identifier.fill('ada@demo.example.test');
    await password.fill('wrong-on-purpose');
    await password.press('Enter');
    await expect(identifier).toBeFocused();
    await expect(identifier).toHaveAttribute('aria-invalid', 'true');
    const recovered = await note('sign-in error recovery');
    // The login field explains its own refusal in its accessible description, and the caret is put back on it.
    expect(recovered.spoken.some((line) => /textbox "Email[^"]*" · says "[^"]*credential/i.test(line))).toBe(true);
    expect(recovered.caret).toContain('[name=email]');

    await identifier.press('Tab');
    await expect(password).toBeFocused();
    await password.fill('password');
    await password.press('Enter');
    await expect(page).toHaveURL(/\/student\/overview$/, { timeout: 30_000 });
    const desk = await note('study desk');
    expect(desk.spoken.filter((line) => line.startsWith('heading "')).length).toBeGreaterThan(0);
    expect(desk.spoken.some((line) => line === 'link "Skip to content"')).toBe(true);
    if (drawer) {
        expect(desk.spoken.some((line) => line === 'button "Menu"'), 'nothing reaches the navigation at this width').toBe(true);
    } else {
        expect(desk.spoken.some((line) => line === 'navigation "Primary"'), 'the primary navigation is not on the page').toBe(true);
    }

    await pressSkip(page);
    await note('after skip to content');

    const paletteField = page.getByRole('textbox', { name: 'Search screens' });
    const offlineLink = page.getByRole('link', { name: /Offline downloads/ }).last();
    await searchByKeyboard(page, 'offline');
    await expect(offlineLink).toBeVisible();
    const matched = await notePalette('search matches');
    expect(matched.spoken.some((line) => line === 'textbox "Search screens"')).toBe(true);
    expect(matched.spoken.some((line) => line.includes('Offline downloads'))).toBe(true);
    await page.keyboard.press('ArrowDown');
    await expect(offlineLink).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/student\/downloads$/, { timeout: 30_000 });
    const landed = await note('search opened the library');
    expect(landed.spoken.some((line) => deskHeadings.some((h) => line.includes(`"${h}"`)))).toBe(true);

    await searchByKeyboard(page, 'nothing called that');
    await expect(page.getByRole('status').filter({ hasText: 'No screen matches' })).toBeVisible();
    const empty = await notePalette('search finds nothing');
    expect(empty.spoken.filter((line) => line.startsWith('link ')).length, 'a search with no matches still offered something to open').toBe(0);
    // The empty message is a live region, and Chrome gives a status node no accessible name of its own, so the
    // words a reader speaks here come from the announcement rather than the tree's line for it.
    expect(empty.announced.some((text) => /No screen matches/i.test(text)), 'the empty search was never announced').toBe(true);
    await page.keyboard.press('Escape');
    await expect(paletteField).toBeHidden();

    await page.goto('/student/overview');
    await expect(page.getByRole('heading', { name: 'Continue learning' })).toBeVisible();
    if (drawer) {
        await page.getByRole('button', { name: 'Menu', exact: true }).focus();
        await page.keyboard.press('Enter');
    }
    await page.getByRole('link', { name: 'My courses', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'My courses', exact: true })).toBeVisible();
    const courses = await note('course register');
    expect(courses.spoken.some((line) => line.includes('Continue DEMO-CSC101'))).toBe(true);
    // A mark is written once and never rewritten (app/Services/Learning/LessonCompletion.php:33), and one database
    // serves every width in a shard, so the completion this step speaks has to be the one this visit earns.
    clearDemoLessonProgress();
    await page.getByRole('link', { name: /Continue DEMO-CSC101/ }).first().focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: /^Lesson 1/ })).toBeVisible();
    const lesson = await note('lesson player');
    expect(lesson.spoken.some((line) => line.includes('Mark complete'))).toBe(true);

    await page.getByRole('button', { name: 'Mark complete' }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByText(/marked complete\./)).toBeVisible({ timeout: 30_000 });
    const announced = await note('lesson marked complete');
    expect(announced.announced.some((text) => /marked complete/i.test(text)), 'the write finished without an announcement').toBe(true);
    await page.reload();
    const settled = await note('progress after reload');
    expect(settled.spoken.some((line) => /Completed/.test(line))).toBe(true);

    const written = recording.read();
    for (const label of steps) {
        expect(written, `the recording never captured ${label}`).toContain(`## ${label}`);
    }
    expect(written).toContain('# screen-reader-journey');
    console.log(`RECORDING ${recording.path} steps=${steps.length}`);
});
