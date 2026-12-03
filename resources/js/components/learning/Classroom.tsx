import { useRef, useState } from 'react';
import type { ClassSession, Recording, Room, Archive, SessionDraft } from '@/types/learning/study';
import type { OfferingScope, SessionSave } from '@/types/learning/classroom';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { AttachRecordingDialog } from './AttachRecordingDialog';
import { ClassroomRegister } from './ClassroomRegister';
import { LeaveGuardDialog } from './LeaveGuardDialog';
import { SessionDrawer, type ClassroomSelection } from './SessionDrawer';
import { SessionTable } from './SessionTable';
import { Recordings } from './Recordings';
import { LiveRoom } from './LiveRoom';
import { Note } from './Parts';
import { ClassroomSaveError } from './classroomRequests';
import { useSessionDepartureGuard } from './useSessionDepartureGuard';

export default function Classroom({ liveClasses, room, archive, save, offeringLookup, offeringScope, persisted, description, attendanceTarget, onAttachRecording }: {
    liveClasses: ClassSession[];
    room: Room | null;
    archive: Archive;
    save: SessionSave;
    offeringLookup?: string;
    offeringScope?: OfferingScope | null;
    persisted?: boolean;
    description?: string;
    attendanceTarget?: ClassSession;
    onAttachRecording?: (session: ClassSession, recordingId: string) => Promise<void>;
}) {
    const [panel, setPanel] = useState<{ selection: ClassroomSelection; open: boolean }>({
        selection: { kind: 'schedule' },
        open: false,
    });
    const [register, setRegister] = useState<ClassSession | null>(null);
    const [attach, setAttach] = useState<Recording | null>(null);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const saving = useRef(false);
    const departure = useSessionDepartureGuard(room !== null);
    const { selection, open } = panel;
    const session = selection.kind === 'details' ? liveClasses.find((row) => row.id === selection.sessionId) : undefined;
    const liveSession = room?.id === undefined ? undefined : liveClasses.find((row) => row.id === room.id);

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

    function openAttendance(next: ClassSession) {
        setPanel((current) => ({ ...current, open: false }));
        setRegister(next);
    }

    function closeAttendance() {
        setRegister(null);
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
                description={description ?? 'Schedule live classes, announce times and links, and capture attendance and participation alongside asynchronous material.'}
                actions={
                    <>
                        {attendanceTarget?.attendanceDataUrl && (
                            <Action icon="chart" variant="outline" onClick={() => openAttendance(attendanceTarget)}>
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
                <LiveRoom
                    room={room}
                    openRegister={liveSession?.attendanceDataUrl ? () => openAttendance(liveSession) : undefined}
                />
                <SessionTable liveClasses={liveClasses} openDetails={openDetails} openSchedule={openSchedule} />
                <Recordings archive={archive} onAttach={onAttachRecording ? setAttach : undefined} />
                <Note tone="sky">
                    Conferencing is vendor neutral. A session can run on any provider that issues a meeting link,
                    and every session keeps its own attendance and participation record.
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
                openAttendance={openAttendance}
            />
            {register !== null && register.attendanceDataUrl && (
                <ClassroomRegister session={register} close={closeAttendance} />
            )}
            {attach !== null && onAttachRecording && (
                <AttachRecordingDialog
                    key={attach.id}
                    recording={attach}
                    sessions={liveClasses}
                    close={() => setAttach(null)}
                    attach={onAttachRecording}
                />
            )}
            <LeaveGuardDialog
                open={departure.pending !== null}
                sessionTitle={room?.title ?? ''}
                url={departure.pending?.url.href ?? null}
                cancel={departure.cancel}
                proceed={departure.proceed}
            />
        </main>
    );
}
