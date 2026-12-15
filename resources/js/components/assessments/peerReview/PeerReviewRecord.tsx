import { LearnerTime } from '@/components/calendar/LearnerTime';
import type { PeerReview, PeerReviewRubric, PeerReviewSelection } from '@/types/assessments/peerReviewDesk';

/**
 * A stored selection is a pair of rubric ids, and a lecturer editing the rubric mints new ones. An id that no
 * longer resolves still keeps its line rather than silently dropping the reviewer's own feedback.
 */
function chosenLevel(rubric: PeerReviewRubric | null, selection: PeerReviewSelection): string {
    const criterion = rubric?.criteria?.find((row) => row.id === selection.criterion) ?? null;
    const level = criterion?.levels.find((row) => row.id === selection.level) ?? null;

    if (criterion === null || level === null) {
        return 'This level is no longer on the rubric';
    }

    return `${criterion.title} · ${level.label} · ${level.points} points`;
}

/** One chosen level and the feedback written under it. */
function ChosenLevel({ rubric, selection }: {
    rubric: PeerReviewRubric | null;
    selection: PeerReviewSelection;
}) {
    return (
        <li className="rounded-lg border border-ink-100 p-3">
            <p className="text-[13px] font-medium text-ink-800">{chosenLevel(rubric, selection)}</p>
            {selection.feedback && (
                <p className="mt-1 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {selection.feedback}
                </p>
            )}
        </li>
    );
}

/**
 * What this reviewer already sent, read back to them and to nobody else. A peer's figure is advice carried on a
 * booking, so it is stated in points alone — no mark, grade or result wording, and never a line the author reads
 * here, because `PeerReviewReader::received()` gives the author only the pseudonym and the comment.
 */
export function PeerReviewRecord({ review }: { review: PeerReview }) {
    const written = review.review;

    if (written === null) {
        return null;
    }

    return (
        <section aria-label="Your review" className="assessment-panel space-y-3">
            <h2 className="text-xl font-semibold tracking-tight">Your review</h2>
            <p className="text-[13px] text-ink-500">
                Sent <LearnerTime instant={written.written} />, under the name {review.alias}.
            </p>
            {written.selections.length > 0 && (
                <ul className="grid gap-2">
                    {written.selections.map((selection) => (
                        <ChosenLevel
                            key={`${selection.criterion}-${selection.level}`}
                            rubric={review.rubric}
                            selection={selection}
                        />
                    ))}
                </ul>
            )}
            {written.points !== null && (
                <p className="text-[13px] text-ink-600">
                    Your review carries {written.points} of {review.maximum} points.
                </p>
            )}
            {written.comment ? (
                <p className="rounded-xl border border-ink-100 p-3.5 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-700">
                    {written.comment}
                </p>
            ) : (
                <p className="text-[13px] text-ink-500">No written comment was sent with this review.</p>
            )}
            <p className="text-[13px] text-ink-500">
                A written review is a record, not a draft. Only your lecturer can put a correction on it.
            </p>
        </section>
    );
}
