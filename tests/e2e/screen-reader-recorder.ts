import { appendFileSync, mkdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import type { CDPSession, Page } from '@playwright/test';

/**
 * The roles a screen reader speaks as it moves through a page.
 *
 * Chrome's accessibility tree also carries the text inside every control, the generic containers around them
 * and the ignored nodes behind them, so reading the whole tree would record a page twice over in noise.
 */
const SPOKEN = new Set([
    'alert', 'banner', 'button', 'cell', 'columnheader', 'combobox', 'complementary', 'contentinfo',
    'definition', 'dialog', 'form', 'gridcell', 'heading', 'link', 'list', 'listitem', 'main', 'navigation',
    'option', 'region', 'row', 'rowgroup', 'rowheader', 'search', 'searchbox', 'status', 'switch', 'tab',
    'table', 'textbox', 'tree', 'treeitem',
]);

type AxProperty = { name: string; value?: { value?: boolean | string } };
type AxNode = {
    role?: { value?: string };
    name?: { value?: string };
    description?: { value?: string };
    ignored?: boolean;
    properties?: AxProperty[];
};

function property(node: AxNode, name: string): boolean | string | undefined {
    return node.properties?.find((entry) => entry.name === name)?.value?.value;
}

/**
 * One line of what the reader would say: the role, the name, and any description or invalid state carried with
 * them. The description is part of the spoken line rather than decoration, which is how a form field explains
 * itself when the label alone is not enough.
 */
function spokenLine(node: AxNode): string | null {
    if (node.ignored === true) {
        return null;
    }
    const role = node.role?.value ?? '';
    const name = (node.name?.value ?? '').trim().replace(/\s+/g, ' ');
    const description = (node.description?.value ?? '').trim().replace(/\s+/g, ' ');
    if (!SPOKEN.has(role) || (name === '' && description === '' && role !== 'main' && role !== 'navigation')) {
        return null;
    }
    const invalid = property(node, 'invalid') === true ? ' · invalid' : '';

    return `${role} "${name}"${description === '' ? '' : ` · says "${description}"`}${invalid}`;
}

/**
 * Where the caret actually is.
 *
 * The tree marks the focused node only while something is focused deliberately, so a page that has just
 * loaded reports the document instead. The live element is recorded beside it because a keyboard journey is
 * about where the next key goes, and the document has no name to speak.
 */
async function caret(page: Page): Promise<string> {
    return page.evaluate(() => {
        const el = document.activeElement as HTMLElement | null;
        if (el === null || el === document.body) {
            return 'the document';
        }
        const named = el.getAttribute('name');
        const described = el.getAttribute('aria-label')
            ?? el.labels?.[0]?.textContent?.trim()
            ?? (el.textContent ?? '').trim().slice(0, 40);

        return [
            el.tagName.toLowerCase(),
            el.id === '' ? '' : `#${el.id}`,
            named === null || named === '' ? '' : `[name=${named}]`,
            described,
        ].filter((part) => part !== '').join(' ');
    });
}

export type SpokenPage = { spoken: string[]; announced: string[]; focused: string | null; caret: string };

/**
 * Records what a screen reader has to speak, on every step of a journey.
 *
 * Chromium answers `Accessibility.getFullAXTree` with the same tree VoiceOver, Narrator and NVDA read from, so
 * this is the real announcement surface rather than a re-derivation of the DOM. Each step is written to a
 * durable file under `.agent-work/` — outside the per-run directory, so the recording outlives the shard that
 * made it — and handed back for the journey to assert against. A step that recorded nothing is a failure, not
 * an empty section.
 */
export class ScreenReaderRecording {
    private constructor(
        private readonly cdp: CDPSession,
        readonly path: string,
    ) {}

    static async begin(page: Page, project: string, subject: string): Promise<ScreenReaderRecording> {
        const shelf = resolve('.agent-work/browser-tests/screen-reader');
        mkdirSync(shelf, { recursive: true });
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Accessibility.enable');
        const recording = new ScreenReaderRecording(cdp, resolve(shelf, `${subject}-${project}.md`));
        appendFileSync(recording.path, `# ${subject} — ${project} viewport\n\nStarted ${new Date().toISOString()}\n`);

        return recording;
    }

    async record(page: Page, label: string): Promise<SpokenPage> {
        const { nodes } = await this.cdp.send('Accessibility.getFullAXTree');
        const typed = nodes as AxNode[];
        const spoken = typed.map(spokenLine).filter((line): line is string => line !== null)
            .filter((line, index, all) => line !== all[index - 1]);
        const live = await page.locator('[role="status"], [role="alert"], [aria-live]:not([aria-live="off"])')
            .filter({ hasNotText: /^$/ })
            .allInnerTexts();
        const announced = live.map((text) => text.replace(/\s+/g, ' ').trim());
        const focused = typed.find((node) => property(node, 'focused') === true);
        const heading = focused === undefined ? null : spokenLine(focused) ?? `${focused.role?.value ?? '?'} unnamed`;
        const caretLine = await caret(page);

        appendFileSync(this.path, [
            `\n## ${label}`,
            `url: ${page.url()}`,
            `focus: ${heading ?? 'nothing marked focused'}`,
            `caret: ${caretLine}`,
            `announced: ${announced.length === 0 ? 'nothing' : announced.join(' | ')}`,
            '',
            ...spoken.slice(0, 160).map((line) => `- ${line}`),
            '',
        ].join('\n'));

        return { spoken, announced, focused: heading, caret: caretLine };
    }

    /** The recording as written, which the journey checks step by step. */
    read(): string {
        return readFileSync(this.path, 'utf8');
    }
}
