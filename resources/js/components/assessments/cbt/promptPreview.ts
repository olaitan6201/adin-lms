/** The blank a gap question shows where its answer goes. */
export const GAP = '___';
/** The question's own words, with the markdown of a stored prompt read out of the way. */
export function plainPrompt(markdown: string): string {
    return markdown
        .replace(/\{\{[a-z]\}\}/g, GAP)
        .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
        .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/[*`>~_#]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * The question's own words for a row that has to stay one line.
 *
 * A stored prompt is markdown: a picture would otherwise print its whole signed address, a link its target,
 * and a gap its marker letter. Those go here so a row says what the question asks, and a long prompt is
 * broken at a word rather than mid-sentence.
 */
export function promptPreview(markdown: string, length = 90): string {
    const plain = plainPrompt(markdown);

    if (plain.length <= length) {
        return plain;
    }

    const cut = plain.slice(0, length);
    const boundary = cut.lastIndexOf(' ');

    return `${(boundary > length * 0.6 ? cut.slice(0, boundary) : cut).trimEnd()}…`;
}
