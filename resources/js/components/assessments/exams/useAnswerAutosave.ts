import { saveAnswer } from './saveAnswer';
import { useEffect, useRef, useState } from 'react';
import { gapMarkers } from '../questions/gapMarkers';
import type { MatchingItem, QuestionKind } from '@/components/assessments/contracts';

/** A written answer, or one box per gap and one match per item for the keyed kinds. */
export type AnswerValue = string | Record<string, string>;
export type Question = {
    id: string;
    kind: QuestionKind;
    prompt: string;
    options: string[];
    matching?: {
        left: MatchingItem[];
        right: MatchingItem[];
    };
    value: AnswerValue;
    revision: number;
};

/**
 * The keys an answer for this question is held under.
 *
 * A matching question is answered per left item and a fill-the-gap question per marker, so the paper
 * is only complete once every key carries something. A gap-fill version written before markers carry
 * no key at all, and keeps the single answer it was drawn with.
 */
export function answerSlots(question: Question): string[] {
    if (question.matching) {
        return question.matching.left.map(({ id }) => id);
    }

    if (question.kind === 'gap_fill') {
        return gapMarkers(question.prompt);
    }

    return [];
}
/** Whether what is already saved is enough to call the question answered. */
function holdsAnswer(saved: AnswerValue, slots: string[]): boolean {
    if (slots.length > 0) {
        return typeof saved === 'object' && slots.every((slot) => (saved[slot] ?? '').trim() !== '');
    }

    return typeof saved === 'string' && saved.trim().length > 0;
}
export function useAnswerAutosave({
    question: q,
    url,
    active,
    onProgress,
}: {
    question: Question;
    url: string;
    active: boolean;
    onProgress: (id: string, dirty: boolean, answered: boolean) => void;
}) {
    const [value, setValue] = useState<AnswerValue>(q.value);
    const [message, setMessage] = useState('Saved');
    const [retry, setRetry] = useState(0);
    const [saved, setSaved] = useState<AnswerValue>(q.value);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const revision = useRef(q.revision);
    const latest = useRef(value);

    useEffect(() => {
        if (!active || saved === value || busy || failed) {
            return;
        }

        const timer = window.setTimeout(async () => {
            setBusy(true);
            setMessage('Saving…');
            try {
                const data = await saveAnswer(url, value, revision.current);
                revision.current = data.revision;
                setSaved(value);
                setMessage(latest.current === value ? 'Saved' : 'Unsaved');
            } catch (error) {
                setFailed(true);
                setMessage(error instanceof Error ? error.message : 'Save failed.');
            } finally {
                setBusy(false);
            }
        }, 450);

        return () => window.clearTimeout(timer);
    }, [value, busy, failed, saved, retry, url, active]);
    const answered = holdsAnswer(saved, answerSlots(q));
    useEffect(
        () => onProgress(q.id, saved !== value || busy, answered),
        [q.id, saved, value, busy, answered, onProgress],
    );
    const edit = (next: AnswerValue) => {
        latest.current = next;
        setValue(next);
        setMessage(next === saved && !busy ? 'Saved' : 'Unsaved');
    };

    function retrySave() {
        setFailed(false);
        setRetry((current) => current + 1);
    }

    return { value, edit, message, failed, retrySave };
}
