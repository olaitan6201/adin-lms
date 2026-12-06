import { canonicaliseGaps, readGaps } from '@/components/ui/controls/gapLetters';

const markerPattern = /\{\{([a-z])\}\}/g;
const firstMarker = 'a';

export const maximumGapMarkers = 10;

export type PromptPart = { type: 'text'; text: string } | { type: 'gap'; marker: string };

/** One blank in the question, with the answer list the authoring panel holds for it. */
export type GapPanel = {
    /** Stable while the question is being written, even when the gaps are renumbered around it. */
    identity: string;
    /** The letter the stored question carries, always consecutive from `a`. */
    marker: string;
    /** One-based position in the order the candidate meets them. */
    ordinal: number;
    /** The words around the blank, so the panel says which sentence it answers. */
    excerpt: string;
};

/**
 * The markers written in the question, in the order the candidate meets them.
 *
 * Document order is the order the server numbers the accepted-answer lists, so the authoring panels
 * and the candidate's blanks both follow it.
 */
export function gapMarkers(prompt: string): string[] {
    const found: string[] = [];

    for (const match of prompt.matchAll(markerPattern)) {
        const marker = match[1];

        if (!found.includes(marker)) {
            found.push(marker);
        }
    }

    return found;
}

/**
 * The number a stored marker carries.
 *
 * The server letters the blanks consecutively from `a` in reading order, so the letter is the position;
 * candidates and reviewers are shown the number instead of the letter the record is keyed by.
 */
export function gapOrdinal(marker: string): number {
    return marker.toLowerCase().charCodeAt(0) - firstMarker.charCodeAt(0) + 1;
}

/**
 * The blanks of a draft question, in reading order, ready for one answer list each.
 *
 * `identity` comes from the draft so a list keeps its answers when a gap is placed before it; `marker`
 * and `ordinal` come from the stored numbering the panel is labelled with.
 */
export function gapSlots(raw: string): GapPanel[] {
    const stored = canonicaliseGaps(raw);

    return readGaps(raw).map((draft) => ({
        ...draft,
        excerpt: gapExcerpt(stored, draft.marker),
    }));
}

/** Plain text for the excerpt under a gap panel: markup, pictures and other gaps carry no wording. */
function plainText(markdown: string): string {
    return markdown
        .replace(markerPattern, '')
        .replace(/!\[[^\]]*\]\([^)]*\)/g, '')
        .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/[#*`>_~]/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * A short run of the question around a gap, so the panel names its blank by the sentence it sits in.
 *
 * Text before the marker is preferred. A gap at the very start shows what follows it instead.
 */
export function gapExcerpt(prompt: string, marker: string): string {
    const label = `{{${marker}}}`;
    const at = prompt.indexOf(label);

    if (at === -1) {
        return '';
    }

    const before = plainText(prompt.slice(0, at));
    const tail = before.slice(-30);

    if (before === '') {
        return `Then: ${plainText(prompt.slice(at + label.length)).slice(0, 30)}`;
    }

    return `…${tail}`;
}

/** Split the question into the sentences and the blanks between them. */
export function splitAtGapMarkers(prompt: string): PromptPart[] {
    const parts: PromptPart[] = [];
    let cursor = 0;

    for (const match of prompt.matchAll(markerPattern)) {
        const start = match.index ?? 0;

        if (start > cursor) {
            parts.push({ type: 'text', text: prompt.slice(cursor, start) });
        }

        parts.push({ type: 'gap', marker: match[1] });
        cursor = start + match[0].length;
    }

    if (cursor < prompt.length) {
        parts.push({ type: 'text', text: prompt.slice(cursor) });
    }

    return parts;
}
