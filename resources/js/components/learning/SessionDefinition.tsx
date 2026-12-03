import { useState, type FormEvent } from 'react';
import { Card } from '@/components/ui/layout/Card';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { ClassSession, SessionDraft } from '@/types/learning/study';
import type { OfferingScope } from '@/types/learning/classroom';
import { SessionBasics } from './SessionBasics';
import { SessionOptions } from './SessionOptions';
import { SessionResources } from './SessionResources';

export function SessionDefinition({ session, save, close, offeringLookup, offeringScope, persisted, busy, errors }: {
    session?: ClassSession;
    save: (draft: SessionDraft) => void;
    close: () => void;
    offeringLookup?: string;
    offeringScope?: OfferingScope | null;
    persisted?: boolean;
    busy: boolean;
    errors: Record<string, string>;
}) {
    const { confirm } = useWorkspaceOverlays();
    const [draft, setDraft] = useState<SessionDraft>(() => ({
        title: session?.title ?? '',
        course: session?.course ?? offeringScope?.label ?? '',
        offering: session?.details?.offering ?? offeringScope?.id,
        date: session?.details?.date ?? '',
        start: session?.details?.start ?? '',
        duration: session?.duration ?? '60 min',
        meetingProvider: session?.details?.meetingProvider
            ?? (session?.details?.meetingLink ? 'custom' : ''),
        meetingLink: session?.details?.meetingLink ?? '',
        clearMeetingLink: false,
        announcement: session?.details?.announcement === 'students' || session?.details?.announcement === 'guardians'
            ? session.details.announcement
            : 'none',
        status: session?.details?.status ?? (session?.state === 'completed' ? 'held' : 'scheduled'),
        recordingMaterialId: session?.details?.recordingMaterialId ?? null,
    }));

    function update(changes: Partial<SessionDraft>) {
        setDraft((current) => ({ ...current, ...changes }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) {
            return;
        }

        const values = new FormData(event.currentTarget);
        const candidate = {
            ...draft,
            title: draft.title.trim(),
            offering: session ? draft.offering : String(values.get('offering') ?? draft.offering ?? ''),
            clearMeetingLink: draft.meetingProvider === '' || (draft.clearMeetingLink ?? false),
        };
        if (candidate.status === 'cancelled' && session?.details?.status !== 'cancelled') {
            confirm({
                title: 'Cancel this class?',
                body: 'The session will be marked cancelled. Its attendance history will be preserved.',
                confirmLabel: 'Cancel class',
                danger: true,
                onConfirm: () => save(candidate),
            });
            return;
        }

        save(candidate);
    }

    const fields = { session, draft, update, errors };
    const label = persisted
        ? draft.announcement === 'none' ? 'Save' : 'Save and announce'
        : 'Save locally';

    return (
        <form className="flex min-h-0 flex-1 flex-col" onSubmit={submit} aria-busy={busy}>
            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" data-scroll>
                {Object.keys(errors).length > 0 && (
                    <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                        {errors.form ?? 'Check the highlighted fields. Your changes have not been saved.'}
                    </div>
                )}
                <fieldset disabled={busy} className="min-w-0 space-y-4">
                    <Card title="Session definition">
                        <div className="space-y-3">
                            <p className="text-sm text-ink-500">
                                {persisted
                                    ? 'Choose an audience to announce this session when saving.'
                                    : 'Demo changes last for this visit only. No announcement is sent.'}
                            </p>
                            <SessionBasics
                                {...fields}
                                offeringLookup={offeringLookup}
                                offeringScope={offeringScope}
                            />
                            <SessionOptions {...fields} />
                        </div>
                    </Card>
                    <SessionResources {...fields} />
                </fieldset>
            </div>
            <div className="flex flex-wrap justify-end gap-2 border-t border-ink-100 p-4">
                <button
                    type="button"
                    className="btn btn-outline"
                    disabled={busy}
                    onClick={close}
                >
                    Close
                </button>
                <button type="submit" className="btn btn-primary" disabled={busy}>
                    {busy ? 'Saving…' : label}
                </button>
            </div>
        </form>
    );
}
