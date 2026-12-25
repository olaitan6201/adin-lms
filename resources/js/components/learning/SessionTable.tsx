import { Link } from '@inertiajs/react';
import type { ClassSession } from '@/types/learning/study';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Action } from '@/components/ui/controls/Action';
import { LearnerTime } from '@/components/calendar/LearnerTime';
import { Table } from '@/components/ui/data-display/Table';

function actionCell(session: ClassSession, openDetails: (sessionId: string) => void) {
    if (session.state !== 'completed') {
        return (
            <button
                type="button"
                className="btn btn-outline btn-sm"
                aria-label={`Details: ${session.title}`}
                onClick={() => openDetails(session.id)}
            >
                Details
            </button>
        );
    }

    if (session.recordingUrl) {
        return (
            <Link
                className="btn btn-outline btn-sm"
                href={session.recordingUrl}
                aria-label={`Recording: ${session.title}`}
            >
                Recording
            </Link>
        );
    }

    return (
        <button
            type="button"
            className="btn btn-outline btn-sm"
            aria-label={`Link recording: ${session.title}`}
            onClick={() => openDetails(session.id)}
        >
            Link recording
        </button>
    );
}

export function SessionTable({ liveClasses, openDetails, openSchedule }: {
    liveClasses: ClassSession[];
    openDetails: (sessionId: string) => void;
    openSchedule: () => void;
}) {
    const rows = liveClasses.map((session) => [
        <div key="session" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{session.title}</p>
            <p className="truncate font-mono text-[11px] text-ink-400">{session.course}</p>
        </div>,
        <LearnerTime
            key="starts"
            instant={session.startsAt}
            className="text-[13px] text-ink-600"
        />,
        <span key="duration" className="text-[13px] text-ink-500">{session.duration}</span>,
        <Badge key="mode" tone={session.mode === 'Recording available' ? 'slate' : 'sky'}>{session.mode}</Badge>,
        <span key="attendance" className="text-[13px] tnum">
            {session.capacity === undefined ? session.attendees : `${session.attendees} / ${session.capacity}`}
        </span>,
        <Badge key="state" tone={session.state === 'completed' ? 'emerald' : session.state === 'cancelled' ? 'rose' : 'amber'}>
            {session.state === 'completed' ? 'Completed' : session.state === 'cancelled' ? 'Cancelled' : 'Scheduled'}
        </Badge>,
        <div key="actions" className="flex justify-end gap-1.5">
            {actionCell(session, openDetails)}
        </div>,
    ]);
    const scheduled = liveClasses.filter((session) => session.state === 'scheduled').length;

    return (
        <Card
            className="[&_th:last-child]:w-[180px]"
            title="Scheduled classes"
            subtitle="Each session carries its own provider room or link: Jitsi and Daily play here, Meet and Zoom open with their provider"
            actions={
                <>
                    <Badge tone="sky">{scheduled} scheduled</Badge>
                    <Action
                        icon="plus"
                        variant="primary"
                        size="sm"
                        onClick={openSchedule}
                    >
                        Schedule class
                    </Action>
                </>
            }
        >
            <Table
                columns={['Session', 'Starts', 'Duration', 'Mode', 'Attendance', 'State', 'Actions']}
                rows={rows}
                rowKeys={liveClasses.map((session) => session.id)}
                scrollLabel="Scheduled classes"
                empty="No classes scheduled. Schedule a class to get started."
            />
        </Card>
    );
}
