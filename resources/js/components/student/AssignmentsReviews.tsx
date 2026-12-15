import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Icon } from '@/components/icons/Icon';
import type {
    StudentPeerReviewReceived,
    StudentPeerReviewRow,
    StudentPeerReviews,
} from '@/types/student/assignments';

/** A booking is still owed only while the server kept a door on it; a written or closed one keeps no badge. */
function owedBadge(assigned: readonly StudentPeerReviewRow[]) {
    const owed = assigned.filter((row) => row.href !== null).length;

    if (owed === 0) {
        return undefined;
    }

    return <Badge tone="amber">{owed} to write</Badge>;
}

/** One pairing. The desk opens only through the href the reader computed; a closed row states its own reason. */
function BookingItem({ row }: { row: StudentPeerReviewRow }) {
    const closed = row.href === null;
    const parts = [row.code, row.work];

    return (
        <li className="flex items-start gap-3 py-3">
            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                <Icon name="chat" className="h-4 w-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium text-ink-800">{row.title}</span>
                <span className="mt-0.5 block text-xs text-ink-500">
                    {parts.filter((part) => part !== '').join(' · ')}
                </span>
                {closed && (
                    <span className="mt-1 block text-xs text-ink-500">
                        This booking reads {row.stateLabel}.
                    </span>
                )}
            </span>
            <span className="flex shrink-0 flex-col items-end gap-2">
                <Badge tone={closed ? 'slate' : 'amber'}>{row.stateLabel}</Badge>
                {row.href !== null && (
                    <Action
                        size="sm"
                        href={row.href}
                        aria-label={`Write your review of ${row.title}`}
                    >
                        Write review
                    </Action>
                )}
            </span>
        </li>
    );
}

/** What came back: the pseudonym and the words only. A peer's figure is never shown to the author. */
function ReceivedItem({ row }: { row: StudentPeerReviewReceived }) {
    return (
        <li className="py-3">
            <p className="text-[13px] font-medium text-ink-800">{row.title}</p>
            <p className="mt-0.5 text-xs text-ink-500">From {row.alias}</p>
            {row.comment ? (
                <p className="mt-2 rounded-xl border border-ink-100 p-3 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {row.comment}
                </p>
            ) : (
                <p className="mt-2 text-[13px] text-ink-500">This review came without a written comment.</p>
            )}
        </li>
    );
}

/** A half of the card. An empty one states its own absence, so it never reads as a panel that failed to load. */
function ReviewHalf({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="space-y-1">
            <h3 className="text-sm font-semibold text-ink-800">{title}</h3>
            {children}
        </div>
    );
}

function assignedList(assigned: readonly StudentPeerReviewRow[]): ReactNode {
    if (assigned.length === 0) {
        return <p className="text-[13px] text-ink-500">You have no reviews to write right now.</p>;
    }

    return (
        <ul className="divide-y divide-ink-100">
            {assigned.map((row) => (
                <BookingItem
                    key={row.id}
                    row={row}
                />
            ))}
        </ul>
    );
}

function receivedList(received: readonly StudentPeerReviewReceived[]): ReactNode {
    if (received.length === 0) {
        return <p className="text-[13px] text-ink-500">Nothing has come back to you yet.</p>;
    }

    return (
        <ul className="divide-y divide-ink-100">
            {received.map((row) => (
                <ReceivedItem
                    key={row.id}
                    row={row}
                />
            ))}
        </ul>
    );
}

/**
 * The learner's peer-review card. Nothing paired and nothing returned means no card at all, the way
 * `AssignmentsSubmissions` and `AssignmentsFeedback` keep their silence, so the register's column count still
 * follows the cards that survive.
 */
export function AssignmentsReviews({ reviews }: { reviews: StudentPeerReviews }) {
    const { assigned, received } = reviews;

    if (assigned.length === 0 && received.length === 0) {
        return null;
    }

    return (
        <Section
            title="Peer reviews"
            subtitle="Work you were paired to review, and what came back to you"
            actions={owedBadge(assigned)}
        >
            <div className="space-y-4">
                <ReviewHalf title="Reviews you were paired to write">
                    {assignedList(assigned)}
                </ReviewHalf>
                <ReviewHalf title="Reviews written about your work">
                    {receivedList(received)}
                </ReviewHalf>
            </div>
        </Section>
    );
}
