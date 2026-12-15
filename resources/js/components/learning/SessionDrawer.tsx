import { useRef } from 'react';
import type { ClassSession, SessionDraft } from '@/types/learning/study';
import type { OfferingScope } from '@/types/learning/classroom';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { SessionDefinition } from './SessionDefinition';
import { StudyIcon } from './Parts';

export type ClassroomSelection = { kind: 'details'; sessionId: string } | { kind: 'schedule' };

type Props = {
    selection: ClassroomSelection;
    session?: ClassSession;
    open: boolean;
    closeSession: () => void;
    save: (draft: SessionDraft) => void;
    offeringLookup?: string;
    offeringScope?: OfferingScope | null;
    persisted?: boolean;
    busy: boolean;
    errors: Record<string, string>;
    openAttendance?: (session: ClassSession) => void;
};

/**
 * Allocated lecturers share a classroom, so the header names the revision the form will post back and whoever
 * last saved it. A person opening a class another lecturer has since edited sees that before they type.
 */
function editedSince(session?: ClassSession) {
    const details = session?.details;
    if (details?.revision === undefined) {
        return null;
    }

    if (details.lastEditedBy) {
        return `Revision ${details.revision}, last changed by ${details.lastEditedBy}`;
    }

    return `Revision ${details.revision}, with no earlier editor recorded`;
}

export function SessionDrawer({ selection, session, open, closeSession, openAttendance, ...editor }: Props) {
    const scheduling = selection.kind === 'schedule';
    const editable = scheduling || Boolean(session?.details);
    const origin = useRef<HTMLElement | null>(null);
    const title = scheduling ? 'Schedule class' : (session?.title ?? 'Session unavailable');
    const heading = session ? `${session.course} · ${session.starts} · ${session.duration}` : '';
    const summary = scheduling
        ? 'Define a new classroom session.'
        : [heading, editedSince(session)].filter(Boolean).join(' · ');

    return (
        <Sheet
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    closeSession();
                }
            }}
        >
            <SheetContent
                className="learning-session-sheet"
                showCloseButton={false}
                onOpenAutoFocus={() => {
                    origin.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                }}
                onCloseAutoFocus={(event) => {
                    if (origin.current?.isConnected) {
                        event.preventDefault();
                        origin.current.focus();
                    }
                }}
            >
                <div className="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <SheetTitle className="text-[15px] text-ink-900">{title}</SheetTitle>
                        <SheetDescription className="mt-0.5 text-[13px] text-ink-500">{summary}</SheetDescription>
                    </div>
                    <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={closeSession}
                        disabled={editor.busy}
                        aria-label="Close panel"
                    >
                        <StudyIcon name="close" className="size-4" />
                    </button>
                </div>
                {editable ? (
                    <SessionDefinition
                        {...editor}
                        session={session}
                        close={closeSession}
                        openAttendance={openAttendance}
                    />
                ) : (
                    <p className="p-5">No session definition is available for this class.</p>
                )}
            </SheetContent>
        </Sheet>
    );
}
