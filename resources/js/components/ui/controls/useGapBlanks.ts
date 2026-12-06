import { useLayoutEffect, type KeyboardEvent, type MouseEvent, type RefObject } from 'react';
import type { Editor } from '@tiptap/react';
import { gapBlankLabel } from './gapLetters';

type GapBlanks = {
    /** The element the editor renders into: its blanks, in document order, are the controls. */
    body: RefObject<HTMLElement | null>;
    /** The editor instance, which arrives after the first render and carries the blanks with it. */
    editor: Editor | null;
    /** Set where the question carries blanks; nothing is labelled or opened without it. */
    enabled: boolean;
    /** How many accepted answers each blank holds, in the order the candidate meets them. */
    counts?: number[];
    /** Opens the answer list of the blank at the given position. */
    select?: (position: number) => void;
    /** Moves with every editor transaction, which is when the blanks are painted again. */
    revision: number;
};

const blankSelector = 'span[data-gap]';

/**
 * Makes each blank in the question the control that opens its own list of accepted answers.
 *
 * The numbering comes from the document and the answer state from the form, so both are written onto the
 * rendered blanks when they appear and after each transaction, rather than stored in the question: the
 * record keeps `{{a}}` and nothing else. A blank answers to a pointer and to Enter and Space, the ways a
 * button does.
 */
export function useGapBlanks({ body, editor, enabled, counts, select, revision }: GapBlanks) {
    useLayoutEffect(() => {
        if (!enabled) {
            return;
        }

        heldBlanks(body).forEach((blank, position) => {
            const answered = (counts?.[position] ?? 0) > 0;

            blank.setAttribute('aria-label', gapBlankLabel(position, answered));

            if (answered) {
                blank.removeAttribute('data-needs-answer');
                return;
            }

            blank.setAttribute('data-needs-answer', '');
        });
    }, [body, editor, enabled, counts, revision]);

    function click(event: MouseEvent<HTMLElement>) {
        const position = pressedBlank(event.target, body, enabled);

        if (position !== null) {
            select?.(position);
        }
    }

    function key(event: KeyboardEvent<HTMLElement>) {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }

        const position = pressedBlank(event.target, body, enabled);

        if (position === null) {
            return;
        }

        event.preventDefault();
        select?.(position);
    }

    return { onBlankClick: click, onBlankKeyDown: key };
}

function heldBlanks(body: RefObject<HTMLElement | null>): HTMLElement[] {
    return Array.from(body.current?.querySelectorAll<HTMLElement>(blankSelector) ?? []);
}

/** The position of the blank an event came from, or null when it did not come from one. */
function pressedBlank(
    target: EventTarget | null,
    body: RefObject<HTMLElement | null>,
    enabled: boolean,
): number | null {
    if (!enabled || !(target instanceof HTMLElement)) {
        return null;
    }

    const blank = target.closest<HTMLElement>(blankSelector);

    return blank === null ? null : heldBlanks(body).indexOf(blank);
}
