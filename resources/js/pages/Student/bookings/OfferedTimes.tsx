import { useState } from 'react';
import { Post } from '@/components/assessments/Post';
import { ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { Disclosure } from '@/components/ui/controls/Disclosure';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Label } from '@/components/ui/label';
import type { BookingSlotRow, BookingSlotState } from '@/types/student/bookings';

/**
 * `BookingSlotResource` words an offer state only as its wire value, unlike `BookingResource` which sends a
 * label and a tone. These are the three states that stop the ask, said the way the board says them.
 */
const STOPPED: Record<Exclude<BookingSlotState, 'open'>, string> = {
    closed: 'Taken down',
    full: 'Full',
    past: 'Already begun',
};

/** `FileBookingRequest::rules` — the note the writer persists against the ask. */
const PURPOSE_MAX = 500;

/** Whether the board may still file an ask: the same rule `SlotPublisher` and the writer recheck under lock. */
function askable(row: BookingSlotRow): boolean {
    return row.state === 'open' && row.seatsFree > 0 && row.requestUrl !== null;
}

/** The seat line, from the two counts the slot carries. A time that has stopped says what stopped it. */
function seatsLine(row: BookingSlotRow): string {
    if (row.state === 'open') {
        return `${row.seatsFree} of ${row.capacity} seats free`;
    }

    return STOPPED[row.state];
}

/** A time not tied to an offering is open to every course the learner is registered on. */
function courseLine(row: BookingSlotRow): string {
    return row.course ?? 'Any registered course';
}

/**
 * The ask. The slot id rides hidden so a card can only file itself, and the note is the one field a learner
 * types; `FileBookingRequest` settles the rest and the writer settles whether they may have the seat.
 */
function AskForm({ row, fallbackUrl, fold }: {
    row: BookingSlotRow;
    fallbackUrl: string;
    fold: () => void;
}) {
    return (
        <Post
            button="Send your ask"
            onSuccess={fold}
            url={row.requestUrl ?? fallbackUrl}
        >
            <input
                name="slot"
                type="hidden"
                value={row.id}
            />
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                What do you want the time for? (optional)
                <ValidatedTextarea
                    maxLength={PURPOSE_MAX}
                    name="purpose"
                    placeholder="Say what you would like to go over."
                    rows={3}
                />
            </Label>
        </Post>
    );
}

/** One offered time: what it is, who is holding it, how many seats remain, and the ask it still accepts. */
function SlotCard({ row, bookUrl }: { row: BookingSlotRow; bookUrl: string }) {
    const available = askable(row);
    const [asking, setAsking] = useState(false);
    const fold = () => setAsking(false);

    return (
        <Card
            bodyClassName="space-y-3 p-5"
            className="h-full"
            subtitle={courseLine(row)}
            title={row.topic}
        >
            {row.brief && (
                <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {row.brief}
                </p>
            )}
            <p className="text-[13px] text-ink-500">
                {row.lecturer ?? 'Your lecturer'}
                {row.department === null ? '' : ` · ${row.department}`}
            </p>
            <p className="text-[13px] text-ink-600">
                <time dateTime={row.iso}>{`${row.date}, ${row.time}–${row.until}`}</time>
                {` · ${row.duration} min`}
            </p>
            <p>
                <Badge tone={available ? 'emerald' : 'slate'}>{seatsLine(row)}</Badge>
            </p>
            {available && (
                <Disclosure
                    label="Ask for this time"
                    onOpenChange={setAsking}
                    open={asking}
                >
                    <AskForm
                        fallbackUrl={bookUrl}
                        fold={fold}
                        row={row}
                    />
                </Disclosure>
            )}
        </Card>
    );
}

type Props = {
    slots: readonly BookingSlotRow[];
    bookUrl: string;
    /** Whether the board is reading one lecturer, which decides which empty state is the honest one. */
    filtered: boolean;
};

/** The times a learner may still ask for. A stopped time keeps its card so the seat count is not a mystery. */
export function OfferedTimes({ slots, bookUrl, filtered }: Props) {
    if (slots.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    description={
                        filtered
                            ? 'That lecturer has no time you can ask for right now. Choose another one, or clear the filter to see every time open to you.'
                            : 'When a lecturer publishes a time you are entitled to reach, it appears here with the seats still free on it.'
                    }
                    icon="calendar"
                    title={filtered ? 'No times open with that lecturer' : 'No lecturer has offered a time yet'}
                />
            </Card>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {slots.map((row) => (
                <SlotCard
                    key={row.id}
                    bookUrl={bookUrl}
                    row={row}
                />
            ))}
        </div>
    );
}
