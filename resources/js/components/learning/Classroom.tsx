import { useRef, useState } from 'react';
import type { ClassSession, Room, Archive, SessionDraft } from '@/types/learning/study';
import type { OfferingScope, SessionSave } from '@/types/learning/classroom';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { SessionDrawer, type ClassroomSelection } from './SessionDrawer';
import { SessionTable } from './SessionTable';
import { Recordings } from './Recordings';
import { LiveRoom } from './LiveRoom';
import { Note } from './Parts';
import { ClassroomSaveError } from './classroomRequests';

export default function Classroom({ liveClasses, room, archive, save, offeringLookup, offeringScope, attendanceUrl, persisted }: {
    liveClasses: ClassSession[];
    room: Room | null;
    archive: Archive;
    save: SessionSave;
    offeringLookup?: string;
    offeringScope?: OfferingScope | null;
    attendanceUrl?: string | null;
    persisted?: boolean;
}) {
    const [panel, setPanel] = useState<{ selection: ClassroomSelection; open: boolean }>({
        selection: { kind: 'schedule' },
        open: false,
    });
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const saving = useRef(false);
    const { selection, open } = panel;
    const session = selection.kind === 'details' ? liveClasses.find((row) => row.id === selection.sessionId) : undefined;

    function openDetails(sessionId: string) {
        setErrors({});
        setPanel({ selection: { kind: 'details', sessionId }, open: true });
    }

    function openSchedule() {
        setErrors({});
        setPanel({ selection: { kind: 'schedule' }, open: true });
    }

    function closeSession() {
        if (!saving.current) {
            setPanel((current) => ({ ...current, open: false }));
        }
    }

    async function saveSession(draft: SessionDraft) {
        if (saving.current) {
            return;
        }

        saving.current = true;
        setBusy(true);
        setErrors({});
        try {
            await save({ ...draft, sessionId: selection.kind === 'details' ? session?.id : undefined });
            setPanel((current) => ({ ...current, open: false }));
        } catch (error) {
            setErrors(error instanceof ClassroomSaveError
                ? error.fields
                : { form: error instanceof Error ? error.message : 'Unable to save. Your draft has been kept.' });
        } finally {
            saving.current = false;
            setBusy(false);
        }
    }

    return (
        <main className="learning-surface">
            <PageHeader
                eyebrow={offeringScope ? `Classroom · ${offeringScope.label}` : 'Classroom'}
                title="Live classroom"
                description="Schedule live classes, announce times and links, and capture attendance and participation alongside asynchronous material."
                actions={
                    <>
                        {attendanceUrl && (
                            <Action icon="chart" variant="outline" href={attendanceUrl}>
                                Attendance report
                            </Action>
                        )}
                        <Action icon="plus" variant="primary" onClick={openSchedule}>
                            Schedule class
                        </Action>
                    </>
                }
            />
            <div className="space-y-5">
                <LiveRoom room={room} />
                <SessionTable liveClasses={liveClasses} openDetails={openDetails} openSchedule={openSchedule} />
                <Recordings archive={archive} />
                <Note tone="sky">
                    Jitsi and Daily rooms play inside this classroom; Google Meet, Zoom and custom links open with
                    their provider. Each class keeps its own attendance register.
                </Note>
            </div>
            <SessionDrawer
                key={selection.kind === 'details' ? selection.sessionId : 'schedule'}
                session={session}
                selection={selection}
                open={open}
                closeSession={closeSession}
                save={saveSession}
                offeringLookup={offeringLookup}
                offeringScope={offeringScope}
                persisted={persisted}
                busy={busy}
                errors={errors}
            />
        </main>
    );
}
