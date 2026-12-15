import { Post } from '@/components/assessments/Post';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { ManagedSlotRow } from '@/types/lecturer/availability';

/** `BookingSlotResource` sends no word for an offer state, so the desk says what it can see. */
function seatWord(row: ManagedSlotRow): string {
    if (row.seatsTaken === 0) {
        return `No seats taken yet · ${row.capacity} free`;
    }

    return `${row.seatsTaken} of ${row.capacity} seats taken`;
}

/**
 * One published time and the single write still open on it. Taking it down releases every seat and tells each
 * learner holding one, which the writer's flash says in full, so the control states that in its own label.
 */
function SlotCard({ row }: { row: ManagedSlotRow }) {
    return (
        <Card
            bodyClassName="space-y-3 p-5"
            subtitle={row.course ?? 'Any course you teach'}
            title={row.topic}
        >
            {row.brief && (
                <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {row.brief}
                </p>
            )}
            <p className="text-[13px] text-ink-600">
                <time dateTime={row.iso}>{`${row.date}, ${row.time}–${row.until}`}</time>
                {` · ${row.duration} min`}
            </p>
            <p className="flex flex-wrap items-center gap-2">
                <Badge tone={row.seatsTaken === 0 ? 'slate' : 'sky'}>{seatWord(row)}</Badge>
            </p>
            <Post
                button="Take this time down"
                url={row.withdrawUrl}
                variant="ghost"
            />
        </Card>
    );
}

/** The times on the board, in meeting order. A withdrawn time leaves the list rather than sitting greyed out. */
export function OfferedTimes({ slots }: { slots: readonly ManagedSlotRow[] }) {
    if (slots.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    description="Nothing you have published is still running or coming up. Offer a time below and your learners can ask for it."
                    icon="calendar"
                    title="You have no times on the board"
                />
            </Card>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {slots.map((row) => (
                <SlotCard
                    key={row.id}
                    row={row}
                />
            ))}
        </div>
    );
}
