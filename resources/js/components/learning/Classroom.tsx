import { SessionTable } from './SessionTable';
import type { ClassSession, Room, Archive, SessionDraft } from '@/types/learning/study';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import { SessionDrawer, type ClassroomSelection } from '@/components/learning/SessionDrawer';
import { Recordings } from './Recordings';
import { LiveRoom } from '@/components/learning/LiveRoom';
import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/learning/Parts';

export default function Classroom({
    liveClasses,
    room,
    archive,
    save,
    offeringLookup,
    persisted,
}: {
    liveClasses: ClassSession[];
    room: Room | null;
    archive: Archive;
    save: (draft: SessionDraft) => void;
    offeringLookup?: string;
    persisted?: boolean;
}) {
    const { openDrawer } = useWorkspaceOverlays();
    const [panel, setPanel] = useState<{
        selection: ClassroomSelection;
        open: boolean;
    }>({
        selection: { kind: 'schedule' },
        open: false,
    });
    const { selection, open } = panel;
    const openDetails = (sessionId: string) => setPanel({ selection: { kind: 'details', sessionId }, open: true });
    const openSchedule = () => setPanel({ selection: { kind: 'schedule' }, open: true });
    const session = selection.kind === 'details' ? liveClasses.find((row) => row.id === selection.sessionId) : undefined;

    function showAttendance() {
        openDrawer({
            title: 'Attendance report',
            description: 'Attendance by classroom session',
            content: (
                <ul>
                    {liveClasses.map((row) => (
                        <li key={row.id}>{row.course} · {row.title}: {row.attendees} joined</li>
                    ))}
                </ul>
            ),
        });
    }

    function closeSession() {
        setPanel({ selection, open: false });
    }

    function saveSession(draft: SessionDraft) {
        save({ ...draft, sessionId: selection.kind === 'details' ? session?.id : undefined });
        closeSession();
    }

    return (
        <main className="learning-surface">
            <PageHeader
                eyebrow="Classroom"
                title="Live classroom"
                description="Schedule live classes, announce times and links, and capture attendance and participation alongside asynchronous material."
                actions={
                    <>
                        <Action icon="chart" variant="outline" onClick={showAttendance}>
                            Attendance report
                        </Action>
                        <Action icon="plus" variant="primary" onClick={openSchedule}>
                            Schedule class
                        </Action>
                    </>
                }
            />

            <div className="space-y-5">
                {room === null ? (
                    <Card title="Live room preview" subtitle="Shown while a scheduled class is in session">
                        <p className="text-sm text-ink-500">
                            No class is in session right now. The scheduled classes below carry their own meeting links and
                            attendance records.
                        </p>
                    </Card>
                ) : (
                    <LiveRoom room={room} />
                )}
                <SessionTable liveClasses={liveClasses} openDetails={openDetails} openSchedule={openSchedule} />
                <Recordings archive={archive} />
                <Note tone="sky">
                    Conferencing is vendor neutral. A session can run on any provider that issues a meeting link, and
                    every session keeps its own attendance and participation record.
                </Note>
            </div>
            <SessionDrawer
                session={session}
                selection={selection}
                open={open}
                closeSession={closeSession}
                save={saveSession}
                offeringLookup={offeringLookup}
                persisted={persisted}
            />
        </main>
    );
}
