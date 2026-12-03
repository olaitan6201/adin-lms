import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerClassroomSession, LecturerClassroomState } from '@/types/lecturer/classroom';

const STATE_TONES: Record<LecturerClassroomState, string> = {
    live: 'rose',
    scheduled: 'sky',
    completed: 'emerald',
    cancelled: 'slate',
};

const COLUMNS = ['Session', 'Starts', 'Duration', 'Mode', 'Attendance', 'State'];

type ScheduledClassesProps = {
    sessions: readonly LecturerClassroomSession[];
    semester: string | null;
    badge: string;
};

/** Both numbers are measured register figures; a zero is a count, not an unknown. */
function attendance(row: LecturerClassroomSession): string {
    return `${row.attendees} / ${row.capacity}`;
}

function sessionCells(rows: readonly LecturerClassroomSession[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="session" className="min-w-0">
            <p className="font-medium text-ink-800">{row.title}</p>
            <p className="font-mono text-[11px] text-ink-400">{row.code}</p>
        </div>,
        <time key="starts" dateTime={row.startsAtIso} className="whitespace-nowrap text-[12.5px] text-ink-600">
            {row.starts}
        </time>,
        <span key="duration" className="tnum text-[13px] text-ink-600">
            {row.duration}
        </span>,
        <Badge key="mode" tone={row.modeTone}>
            {row.mode}
        </Badge>,
        <span key="attendance" className="tnum text-[13px] text-ink-600">
            {attendance(row)}
        </span>,
        <Badge key="state" tone={STATE_TONES[row.state]}>
            {row.stateLabel}
        </Badge>,
    ]);
}

/** The term is the register's real scope; the fallback names the allocation scope instead. */
function subtitle(semester: string | null): string {
    if (semester === null) {
        return 'Across all your allocated courses';
    }

    return semester;
}

export function ScheduledClasses({ sessions, semester, badge }: ScheduledClassesProps) {
    const countBadge = badge === '' ? undefined : <Badge tone="sky">{badge}</Badge>;

    return (
        <Section title="Scheduled classes" subtitle={subtitle(semester)} actions={countBadge}>
            {sessions.length === 0 ? (
                <EmptyState
                    icon="video"
                    title="No classes are scheduled for your courses"
                    description="A class appears here once it is timetabled for an offering allocated to you."
                />
            ) : (
                <Table
                    columns={COLUMNS}
                    rows={sessionCells(sessions)}
                    rowKeys={sessions.map((session) => session.id)}
                    caption="Classes in your allocated courses"
                    scrollLabel="Classes in your allocated courses"
                />
            )}
        </Section>
    );
}
