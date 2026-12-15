import { Post } from '@/components/assessments/Post';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { BookingRow } from '@/types/student/bookings';

/** The meeting door, when the lecturer attached one and the ask reached the states that earn it. */
function joinLink(row: BookingRow) {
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

/** One ask and where it got to: the state word and tone are the enum's, the note is the lecturer's. */
function AskItem({ row }: { row: BookingRow }) {
    // `holdsSeat` is the server's own answer to whether the seat is still this learner's, so it is what decides
    // a give-back. `cancelUrl` is read alongside it rather than standing in for it.
    const cancelUrl = row.holdsSeat ? row.cancelUrl : null;

    return (
        <li className="flex flex-wrap items-start gap-3 py-3">
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium text-ink-800">{row.topic}</span>
                <span className="mt-0.5 block text-xs text-ink-500">
                    <time dateTime={row.iso}>{`${row.date}, ${row.time}–${row.until}`}</time>
                    {row.lecturer === null ? '' : ` · ${row.lecturer}`}
                </span>
                {row.purpose !== null && (
                    <span className="mt-1 block text-xs break-words whitespace-pre-wrap text-ink-600">
                        {`You asked: ${row.purpose}`}
                    </span>
                )}
                {row.decisionNote !== null && (
                    <span className="mt-1 block text-xs break-words whitespace-pre-wrap text-ink-600">
                        {`Their note: ${row.decisionNote}`}
                    </span>
                )}
            </span>
            <span className="flex shrink-0 flex-col items-end gap-2">
                <Badge tone={row.tone}>{row.label}</Badge>
                {joinLink(row)}
                {cancelUrl !== null && (
                    <Post
                        button="Give back my seat"
                        url={cancelUrl}
                        variant="ghost"
                    />
                )}
            </span>
        </li>
    );
}

type Props = {
    bookings: readonly BookingRow[];
    calendarHref: string;
};

/** Asks this learner has filed. None at all means no list, the way the rest of the board's lists behave. */
export function YourAsks({ bookings, calendarHref }: Props) {
    if (bookings.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    action={
                        <Action
                            href={calendarHref}
                            icon="calendar"
                        >
                            See your calendar
                        </Action>
                    }
                    description="An ask you send from the board above appears here and stays while the seat is yours, whether or not it was accepted."
                    icon="hourglass"
                    title="You have not asked for a time yet"
                />
            </Card>
        );
    }

    return (
        <Card
            bodyClassName="p-5"
            subtitle="What you asked for, and what your lecturer answered"
            title="Your asks"
        >
            <ul className="divide-y divide-ink-100">
                {bookings.map((row) => (
                    <AskItem
                        key={row.id}
                        row={row}
                    />
                ))}
            </ul>
        </Card>
    );
}
