import { useCallback, useEffect, useRef, useState } from 'react';
import type { PaperQuestion, QuestionProgress } from './paperProps';

/**
 * What the paper's autosaves have reported during this visit.
 *
 * The map is only what the question hooks hand up: `answered` comes from a save the server acknowledged,
 * never from what has been typed, and the stamp records the moment unsaved work became saved. A question
 * whose save is still in flight and a question on screen are counted the same way because both are
 * mounted, which is what makes an aggregate line about all of them true.
 */
export function usePaperProgress(questions: PaperQuestion[]) {
    const [progress, setProgress] = useState<Record<string, QuestionProgress>>({});
    const [acknowledgedAt, setAcknowledgedAt] = useState<number | null>(null);
    const wasDirty = useRef(false);
    const saving = questions.some(({ id }) => progress[id]?.dirty === true);
    const change = useCallback((id: string, dirty: boolean, answered: boolean) => {
        setProgress((previous) =>
            previous[id]?.dirty === dirty && previous[id]?.answered === answered
                ? previous
                : { ...previous, [id]: { dirty, answered } },
        );
    }, []);

    useEffect(() => {
        if (wasDirty.current && !saving) {
            setAcknowledgedAt(Date.now());
        }

        wasDirty.current = saving;
    }, [saving]);

    return { change, progress, saving, acknowledgedAt };
}
