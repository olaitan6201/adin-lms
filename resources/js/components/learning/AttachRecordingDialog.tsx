import { useState } from 'react';
import type { ClassSession, Recording } from '@/types/learning/study';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { StudyIcon } from './Parts';

type Props = {
    recording: Recording;
    sessions: ClassSession[];
    close: () => void;
    attach: (session: ClassSession, recordingId: string) => Promise<void>;
};

export function AttachRecordingDialog({ recording, sessions, close, attach }: Props) {
    const candidates = sessions.filter(
        (session) => session.state !== 'cancelled' && session.course === recording.course,
    );
    const [selected, setSelected] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function submit() {
        const session = candidates.find((candidate) => candidate.id === selected);
        if (session === undefined || busy) {
            return;
        }

        setBusy(true);
        setError(null);
        try {
            await attach(session, recording.id);
            close();
        } catch (failure) {
            setError(failure instanceof Error ? failure.message : 'Unable to attach the recording.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <Sheet
            open
            onOpenChange={(open) => {
                if (!open && !busy) {
                    close();
                }
            }}
        >
            <SheetContent className="learning-session-sheet" showCloseButton={false}>
                <div className="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <SheetTitle className="text-[15px] text-ink-900">Attach recording</SheetTitle>
                        <SheetDescription className="mt-0.5 text-[13px] text-ink-500">
                            {recording.title} · {recording.course}
                        </SheetDescription>
                    </div>
                    <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={close}
                        disabled={busy}
                        aria-label="Close panel"
                    >
                        <StudyIcon name="close" className="size-4" />
                    </button>
                </div>
                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" data-scroll>
                    {error !== null && (
                        <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                            {error}
                        </div>
                    )}
                    <fieldset className="space-y-2" disabled={busy}>
                        <legend className="text-sm font-medium text-ink-700">Choose the class this recording belongs to</legend>
                        {candidates.length === 0 && (
                            <p className="text-sm text-ink-500">
                                No class in {recording.course} can take this recording.
                            </p>
                        )}
                        {candidates.map((session) => (
                            <label
                                key={session.id}
                                className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-ink-100 px-3 py-2.5 text-sm hover:border-brand-200"
                            >
                                <input
                                    type="radio"
                                    name="attach-session"
                                    value={session.id}
                                    checked={selected === session.id}
                                    onChange={() => setSelected(session.id)}
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    <span className="block truncate font-medium text-ink-800">{session.title}</span>
                                    <span className="block text-[12px] text-ink-500">{session.starts} · {session.duration}</span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                </div>
                <div className="flex flex-wrap justify-end gap-2 border-t border-ink-100 p-4">
                    <button
                        type="button"
                        className="btn btn-outline"
                        onClick={close}
                        disabled={busy}
                    >
                        Close
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={submit}
                        disabled={busy || selected === ''}
                    >
                        {busy ? 'Attaching…' : 'Attach recording'}
                    </button>
                </div>
            </SheetContent>
        </Sheet>
    );
}
