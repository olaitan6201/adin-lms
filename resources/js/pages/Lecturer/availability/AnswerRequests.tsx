import { Disclosure } from '@/components/ui/controls/Disclosure';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { DeskRequestRow } from '@/types/lecturer/availability';
import { DecideForm } from './DecideForm';

/** The four answers a request still has open, in the order a lecturer reads them. */
const ANSWERS = ['confirmed', 'declined', 'completed', 'no_show'] as const;

/** One ask on the queue: who it is from, what they asked for, and the time it would take. */
function RequestCard({ row }: { row: DeskRequestRow }) {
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
            {row.purpose !== null && (
                <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {`Asked for: ${row.purpose}`}
                </p>
            )}
            <Disclosure label="Answer this request">
                <DecideForm
                    answers={ANSWERS}
                    decideUrl={row.decideUrl}
                />
            </Disclosure>
        </Card>
    );
}

/** The queue, oldest ask first. An empty queue is the good state and says so. */
export function AnswerRequests({ requests }: { requests: readonly DeskRequestRow[] }) {
    if (requests.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    description="Nothing is waiting on you. A learner who asks for one of your times appears here until you answer."
                    icon="inbox"
                    title="No requests waiting"
                />
            </Card>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {requests.map((row) => (
                <RequestCard
                    key={row.id}
                    row={row}
                />
            ))}
        </div>
    );
}
