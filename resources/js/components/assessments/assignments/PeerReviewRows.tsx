import { AssignmentDownload } from './AssignmentDownload';
import { RecordName } from '@/components/assessments/RecordDetails';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import {
    peerReviewStateTones,
    type PeerReviewAggregate,
    type PeerReviewBooking,
    type PeerReviewCounts,
    type PeerReviewRow,
    type PeerReviewer,
} from '@/types/assessments/peerReviews';

const counts: [keyof PeerReviewCounts, string][] = [
    ['scripts', 'Scripts'],
    ['booked', 'Booked'],
    ['written', 'Written'],
    ['waiting', 'Waiting'],
    ['declined', 'Declined'],
];

/** How far the bookings have got, in the desk's own words for each figure. */
function Standing({ values }: { values: PeerReviewCounts }) {
    return (
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
            {counts.map(([key, label]) => (
                <div key={key} className="kpi">
                    <dt className="kpi-label">{label}</dt>
                    <dd className="kpi-value">{values[key]}</dd>
                </div>
            ))}
        </dl>
    );
}

/** The name only a marker's desk is given. A team booking arrives once, so it is not said twice. */
function reviewerName(reviewer: PeerReviewer): string {
    if (reviewer.team !== null && reviewer.team !== reviewer.matric) {
        return `${reviewer.matric} · ${reviewer.team}`;
    }

    return reviewer.matric;
}

function Booking({ review }: { review: PeerReviewBooking }) {
    return (
        <li className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
                <Badge tone={peerReviewStateTones[review.state]}>{review.stateLabel}</Badge>
                <span className="text-[13px] font-medium text-ink-800">{review.alias}</span>
                {review.points !== null && (
                    <span className="tnum text-[13px] text-ink-700">{review.points}</span>
                )}
                {review.reviewer !== null && (
                    <span className="font-mono text-[11px] text-ink-400">
                        {reviewerName(review.reviewer)}
                    </span>
                )}
            </div>
            {review.comment && (
                <p className="mt-1 whitespace-pre-wrap text-[13px] text-ink-600">{review.comment}</p>
            )}
            {review.written !== null && (
                <p className="mt-1 text-[11px] text-ink-400">
                    Written{' '}
                    <time dateTime={review.written}>{new Date(review.written).toLocaleString()}</time>
                </p>
            )}
        </li>
    );
}

/** Every booking on one script. A blind plan leaves only the pseudonym, and that is all the row shows. */
function Bookings({ reviews }: { reviews: PeerReviewBooking[] }) {
    if (reviews.length === 0) {
        return <p className="text-[13px] text-ink-500">No reviewer booked for this script yet.</p>;
    }

    return (
        <ul className="min-w-0 space-y-2.5">
            {reviews.map((review) => (
                <Booking key={review.id} review={review} />
            ))}
        </ul>
    );
}

/** The mean of the reviews written. It is offered to the marker and is never the mark itself. */
function PeerFigure({ aggregate, influence }: { aggregate: PeerReviewAggregate; influence: string }) {
    return (
        <div className="min-w-0">
            <p className="tnum text-[15px] font-semibold text-ink-900">{aggregate.mean ?? '—'}</p>
            <p className="text-[11px] text-ink-500">{`${aggregate.reviews} written · ${influence}`}</p>
        </div>
    );
}

function Script({ row, url }: { row: PeerReviewRow; url: string }) {
    const party = row.team ?? (row.authors.length > 0 ? row.authors.join(', ') : `Script ${row.revision}`);

    return (
        <div className="min-w-0 space-y-1.5">
            <RecordName meta={`Revision ${row.revision}`} name={party} />
            <p className="text-[11px] text-ink-500">
                <time dateTime={row.submitted}>{new Date(row.submitted).toLocaleString()}</time>
                {row.late && <Badge tone="amber">Late</Badge>}
            </p>
            {row.files.map((id) => (
                <AssignmentDownload key={id} id={id} url={url}>
                    Download submission
                </AssignmentDownload>
            ))}
        </div>
    );
}

type Props = {
    counts: PeerReviewCounts;
    influence: string;
    rows: PeerReviewRow[];
    url: string;
};

/** Every script handed in, the reviewers booked on it, and the peer figure the written reviews give. */
export function PeerReviewRows({ counts: standing, influence, rows, url }: Props) {
    return (
        <section className="min-w-0 space-y-4">
            <h2 className="text-xl font-semibold tracking-tight">Scripts and reviewers</h2>
            <Standing values={standing} />
            <Table
                caption="Peer review booked against each submitted script"
                columns={['Script', 'Reviewers', 'Peer figure']}
                empty="No work has been handed in for this assignment yet."
                rowKeys={rows.map((row) => row.version)}
                rows={rows.map((row) => [
                    <Script key="script" row={row} url={url} />,
                    <Bookings key="bookings" reviews={row.reviews} />,
                    <PeerFigure key="figure" aggregate={row.aggregate} influence={influence} />,
                ])}
                scrollLabel="Scripts and the reviewers booked on each"
            />
        </section>
    );
}
