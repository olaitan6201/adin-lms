import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { SubmitButton } from '@/components/forms/PortalForm';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { savedNote } from './questionCopy';
import { useUnsavedGuard } from './useUnsavedGuard';

type Props = {
    /** Whether anything in the form differs from the record it opened with. */
    dirty: boolean;
    processing: boolean;
    submitLabel: string;
    cancelHref: string;
    /** The bank the question was filed in, so the note names where it went. */
    topic: string;
    /** The revision being written, absent while the first one is still being made. */
    revision?: number;
    /** Set once the record is written, replacing the bare "Saved." the desk used to show. */
    successful: boolean;
};

/**
 * The save row, and the two deliberate ways out of a question that is not saved yet.
 *
 * Escape is answered here rather than by the drawer because only the form knows what is unsaved: the guard
 * holds the panel open and points at these controls. Cancel on a draft asks first, so a keystroke aimed at
 * the wrong button cannot cost an hour of authoring, and leaving stays something the author presses twice.
 */
export function QuestionSaveRow({
    dirty,
    processing,
    submitLabel,
    cancelHref,
    topic,
    revision,
    successful,
}: Props) {
    const row = useRef<HTMLDivElement>(null);
    const held = useUnsavedGuard(dirty, row);
    const [discarding, setDiscarding] = useState(false);

    function leave() {
        router.visit(cancelHref);
    }

    function keepWriting() {
        setDiscarding(false);
    }

    function askToLeave() {
        if (dirty) {
            setDiscarding(true);
            return;
        }

        leave();
    }

    return (
        <div ref={row} className="grid gap-3">
            {held && !discarding && (
                <Note tone="amber">
                    Your question is not saved yet. Press Cancel to leave without saving.
                </Note>
            )}
            {successful && (
                <Note tone="emerald">{savedNote(topic, revision)}</Note>
            )}
            {discarding ? (
                <DiscardQuestion onStay={keepWriting} onLeave={leave} />
            ) : (
                <div className="flex flex-wrap items-center gap-4">
                    <SubmitButton processing={processing}>{submitLabel}</SubmitButton>
                    <Action variant="ghost" onClick={askToLeave}>
                        Cancel
                    </Action>
                </div>
            )}
        </div>
    );
}

function DiscardQuestion({ onStay, onLeave }: { onStay: () => void; onLeave: () => void }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-3">
            <p role="alert" className="text-[13px] font-medium text-amber-900">
                Discard this question? Nothing has been saved.
            </p>
            <div className="flex flex-wrap gap-2">
                <Action autoFocus variant="outline" onClick={onStay}>
                    Keep writing
                </Action>
                <Action variant="danger" onClick={onLeave}>
                    Discard it
                </Action>
            </div>
        </div>
    );
}
