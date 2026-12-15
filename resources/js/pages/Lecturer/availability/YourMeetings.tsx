import { Disclosure } from '@/components/ui/controls/Disclosure';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { DeskAgendaRow } from '@/types/lecturer/availability';
import { DecideForm } from './DecideForm';

/** How a meeting that has gone by ended is recorded, on the same endpoint that answered the ask. */
const LATE_ANSWERS = ['completed', 'no_show'] as const;

/** Whether the sitting is behind the desk, which is when a recorded outcome is the only answer left to give. */
function lapsed(row: DeskAgendaRow): boolean {
    return row.state === 'confirmed' && new Date(row.iso).getTime() < Date.now();
}

/** The answer already recorded, worded from the two fields only the staff desk is given. */
function decisionLine(row: DeskAgendaRow): string {
    if (row.decidedAt === null) {
        return '';
    }

    return `Answered ${row.decidedAt}${row.decidedBy === null ? '' : ` by ${row.decidedBy}`}`;
}

/** The door, when the time carries a meeting the learner was given a way into. */
function joinLink(row: DeskAgendaRow) {
    if (row.joinUrl === null) {
        return null;
    }

    const label = row.meeting === null ? 'Join the meeting' : `Join ${row.meeting.label}`;

    return (
        <a
            className="btn btn-sm btn-primary"
            href={row.joinUrl}
            rel="noopener noreferrer"
            target="_blank"
        >
            {label}
        </a>
    );
}

/** One meeting: who is coming, when, the door, and the outcome once the time has gone. */
function MeetingCard({ row }: { row: DeskAgendaRow }) {
    return (
        <Card
            bodyClassName="space-y-3 p-5"
            subtitle={row.student ?? 'A learner'}
            title={row.topic}
        >
            <p className="text-[13px] text-ink-600">
                <time dateTime={row.iso}>{`${row.date}, ${row.time}–${row.until}`}</time>
                {row.course === null ? '' : ` · ${row.course}`}
            </p>
            <p className="flex flex-wrap items-center gap-2">
                <Badge tone={row.tone}>{row.label}</Badge>
                {joinLink(row)}
            </p>
            {row.decidedAt !== null && (
                <p className="text-xs text-ink-500">{decisionLine(row)}</p>
            )}
            {row.decisionNote !== null && (
                <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {`Your note: ${row.decisionNote}`}
                </p>
            )}
            {lapsed(row) && (
                <Disclosure label="Record how it went">
                    <DecideForm
                        answers={LATE_ANSWERS}
                        decideUrl={row.decideUrl}
                    />
                </Disclosure>
            )}
        </Card>
    );
}

/** Meetings this desk is keeping, in meeting order, with the recent ones and how they ended. */
export function YourMeetings({ agenda }: { agenda: readonly DeskAgendaRow[] }) {
    if (agenda.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    description="Nothing is booked in with you. Accepted times appear here, and a time that has gone by keeps the outcome you recorded for it."
                    icon="calendarCheck"
                    title="You have no meetings kept"
                />
            </Card>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {agenda.map((row) => (
                <MeetingCard
                    key={row.id}
                    row={row}
                />
            ))}
        </div>
    );
}
