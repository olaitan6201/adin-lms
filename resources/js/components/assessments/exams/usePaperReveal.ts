import { useCallback, useLayoutEffect, useRef, useState } from 'react';
import type { PaperQuestion } from './paperProps';

/** The question the paper opens on: the first one the server holds no answer for, else the first. */
function firstUnanswered(questions: PaperQuestion[]): number {
    const index = questions.findIndex((question) => !question.value);

    return index === -1 ? 0 : index;
}

/** The ends of the paper are boundaries, so stepping past one stays on the current question. */
function clamp(index: number, total: number): number {
    return Math.min(Math.max(index, 0), Math.max(total - 1, 0));
}

/**
 * Which question the learner is looking at, with the focus that follows a move.
 *
 * Only one section is revealed at a time and the rest are hidden rather than unmounted, so an answer
 * mid-keystroke in a hidden question keeps its draft and keeps saving. Focus moves to the revealed panel
 * after the hidden attribute lifts, which is what announces `Question n of N` to a screen reader and
 * puts the next Tab on the answer rather than back on the control that moved it.
 */
export function usePaperReveal(questions: PaperQuestion[]) {
    const [revealed, setRevealed] = useState(() => firstUnanswered(questions));
    const panels = useRef(new Map<string, HTMLElement>());
    const shown = useRef(false);
    const rememberPanel = useCallback((id: string, node: HTMLElement | null) => {
        if (node === null) {
            panels.current.delete(id);

            return;
        }

        panels.current.set(id, node);
    }, []);
    const reveal = useCallback((index: number) => {
        setRevealed(clamp(index, questions.length));
    }, [questions.length]);
    const step = useCallback((delta: number) => {
        setRevealed((current) => clamp(current + delta, questions.length));
    }, [questions.length]);

    useLayoutEffect(() => {
        if (!shown.current) {
            shown.current = true;

            return;
        }

        const question = questions[revealed];

        if (question !== undefined) {
            panels.current.get(question.id)?.focus();
        }
    }, [questions, revealed]);

    return { revealed, rememberPanel, reveal, step };
}
