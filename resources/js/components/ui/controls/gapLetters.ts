export const maximumGapNodes = 10;

const firstLetter = 'a'.charCodeAt(0);
const writtenMarker = /\{\{([a-zA-Z])\}\}/g;

/** The letter a gap at the given position is written with on the wire. */
export function gapLetter(position: number): string {
    return String.fromCharCode(firstLetter + position);
}

/** A blank in a draft question: the panel key, the stored letter, and the number the author reads. */
export type GapDraft = { identity: string; marker: string; ordinal: number };

/**
 * Number every blank from the first one onwards, in the order it appears.
 *
 * The editor gives a blank a letter that stays with it while the question is written, so the stored text
 * is renumbered here rather than at each keystroke. A pasted or hand-typed marker is rewritten by the
 * same pass, which makes the server's consecutive-from-`a` rule unreachable from the form.
 */
export function canonicaliseGaps(markdown: string): string {
    let position = 0;

    return markdown.replace(writtenMarker, () => {
        const marker = gapLetter(position);

        position += 1;

        return `{{${marker}}}`;
    });
}

/**
 * What a blank announces to the person tabbing through the question.
 *
 * The blank is the only way to reach its accepted answers, so the announcement says both which gap it is
 * and whether that gap can be scored yet; the number counts from one the way the candidate reads them.
 */
export function gapBlankLabel(position: number, answered: boolean): string {
    const gap = `Gap ${position + 1}`;

    return answered
        ? `${gap}: accepted answers set, press to edit them`
        : `${gap}: no accepted answers yet, press to add them`;
}

/**
 * The blanks of a draft, in reading order, each keyed to the letter it was written with.
 *
 * `identity` lets an accepted-answer list keep what it holds when a gap is placed before it; `marker` and
 * `ordinal` are the stored numbering and the number the panel is labelled with.
 */
export function readGaps(raw: string): GapDraft[] {
    const drafts: GapDraft[] = [];
    const taken: string[] = [];
    let position = 0;

    for (const written of raw.matchAll(writtenMarker)) {
        const letter = written[1].toLowerCase();
        const identity = taken.includes(letter) ? `${letter}-${position + 1}` : letter;

        taken.push(identity);
        drafts.push({ identity, marker: gapLetter(position), ordinal: position + 1 });
        position += 1;
    }

    return drafts;
}
