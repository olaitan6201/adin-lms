/**
 * The pictures a question text carries.
 *
 * The editor stores the canonical figure path and the server hands every reader the same markdown
 * with a freshly signed URL, so the only thing a reader has to do is turn `![alt](src)` back into an
 * image without pretending to be a markdown renderer.
 */
const figurePattern = /!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/g;

export type TextPart =
    | { type: 'text'; text: string }
    | { type: 'figure'; alt: string; src: string };

/** The text cut at every figure, so a reader keeps the order the lecturer wrote. */
export function splitAtFigures(text: string): TextPart[] {
    const parts: TextPart[] = [];
    let cursor = 0;

    for (const match of text.matchAll(figurePattern)) {
        if (match.index > cursor) {
            parts.push({ type: 'text', text: text.slice(cursor, match.index) });
        }

        parts.push({ type: 'figure', alt: match[1], src: match[2] });
        cursor = match.index + match[0].length;
    }

    if (cursor < text.length) {
        parts.push({ type: 'text', text: text.slice(cursor) });
    }

    return parts;
}
