import { Node, mergeAttributes, type Editor } from '@tiptap/core';
import { gapLetter, maximumGapNodes } from './gapLetters';

type GapMarkerOptions = {
    /** Set where the author places blanks: each one becomes reachable and opens its own answer list. */
    interactive: boolean;
};

/**
 * A blank the candidate types into, carried inside the question as one object rather than as text.
 *
 * The author never types a brace: the button writes the next unused letter, the editor shows an ordinal
 * disc, and one Backspace removes the whole blank. The letter stays with the blank while the question is
 * being written, so a gap placed in the middle of a sentence cannot move the answers of the gaps after
 * it; the consecutive letters the contract wants are derived from document order when the markdown is
 * read out.
 *
 * In the authoring editor the blank is also a control: `interactive` makes one press open that gap's list of
 * accepted answers, which is the only place those answers are written.
 */
export const GapMarker = Node.create<GapMarkerOptions>({
    name: 'gap',
    group: 'inline',
    inline: true,
    atom: true,
    selectable: true,
    draggable: false,

    addOptions() {
        return { interactive: false };
    },

    addAttributes() {
        return {
            marker: {
                default: 'a',
                parseHTML: (element) => element.getAttribute('data-marker') ?? 'a',
                renderHTML: (attributes) => ({ 'data-marker': attributes.marker }),
            },
        };
    },

    parseHTML() {
        return [{ tag: 'span[data-gap]' }];
    },

    renderHTML({ HTMLAttributes }) {
        const control = this.options.interactive === true;

        return [
            'span',
            mergeAttributes(HTMLAttributes, {
                'data-gap': '',
                class: 'gap-blank',
                role: control ? 'button' : 'img',
                'aria-label': 'Answer blank',
                ...(control ? { tabindex: '0' } : {}),
            }),
        ];
    },

    markdownTokenName: 'gap',

    markdownTokenizer: {
        name: 'gap',
        level: 'inline',
        start: '{{',
        tokenize: (src) => {
            const written = /^\{\{([a-zA-Z])\}\}/.exec(src);

            if (written === null) {
                return undefined;
            }

            return {
                type: 'gap',
                raw: written[0],
                marker: written[1].toLowerCase(),
            };
        },
    },

    parseMarkdown: (token, helpers) => {
        const marker = (token as { marker?: unknown }).marker;

        return helpers.createNode('gap', {
            marker: typeof marker === 'string' ? marker.toLowerCase() : 'a',
        });
    },

    renderMarkdown: (node) => `{{${node.attrs?.marker ?? 'a'}}}`,

    addCommands() {
        return {
            insertGap: () => ({ commands, state }) => {
                if (!state.selection.$from.parent.type.isTextblock) {
                    return false;
                }

                const held = countGapsIn(state);
                const used = usedLetters(state);

                if (held >= maximumGapNodes) {
                    return false;
                }

                const letter = firstFreeLetter(used);

                if (letter === null) {
                    return false;
                }

                return commands.insertContent({ type: 'gap', attrs: { marker: letter } });
            },
        };
    },
});

/** Walk the question once and return how many blanks it holds and the letters they carry. */
function eachGap(state: Editor['state'], visit: (marker: string) => void): void {
    state.doc.descendants((node) => {
        if (node.type.name === 'gap') {
            visit(String(node.attrs.marker));
        }
    });
}

function countGapsIn(state: Editor['state']): number {
    let held = 0;

    eachGap(state, () => {
        held += 1;
    });

    return held;
}

function usedLetters(state: Editor['state']): Set<string> {
    const used = new Set<string>();

    eachGap(state, (marker) => used.add(marker));

    return used;
}

/**
 * The lowest letter no blank in this question is using.
 *
 * A blank keeps its letter for the session, so the letter is what ties an accepted-answer list to it.
 * Reusing a freed letter rather than the next position means a gap placed in the middle of a sentence
 * cannot arrive wearing another gap's identity and take its answers.
 */
function firstFreeLetter(used: Set<string>): string | null {
    for (let position = 0; position < 26; position += 1) {
        const letter = gapLetter(position);

        if (!used.has(letter)) {
            return letter;
        }
    }

    return null;
}

declare module '@tiptap/core' {
    interface Commands<ReturnType> {
        gapMarker: {
            insertGap: () => ReturnType;
        };
    }
}

/** How many blanks the question holds, which is what caps the toolbar's gap button. */
export function countGaps(editor: Editor | null): number {
    return editor === null ? 0 : countGapsIn(editor.state);
}
