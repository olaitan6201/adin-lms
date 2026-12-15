import { Head } from '@inertiajs/react';
import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Post } from '@/components/assessments/Post';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { PeerReviewForm } from '@/components/assessments/peerReview/PeerReviewForm';
import { PeerReviewRecord } from '@/components/assessments/peerReview/PeerReviewRecord';
import type { PeerReview, PeerReviewFile } from '@/types/assessments/peerReviewDesk';

/** The desk's own file route is the only door to a script, and it names no file — so the row is numbered. */
function AttachmentList({ files }: { files: readonly PeerReviewFile[] }) {
    return (
        <ul className="grid gap-2">
            {files.map((file, position) => (
                <li key={file.id}>
                    <Action
                        size="sm"
                        icon="download"
                        href={file.href}
                        aria-label={`Download attachment ${position + 1} of ${files.length}`}
                    >
                        Attachment {position + 1}
                    </Action>
                </li>
            ))}
        </ul>
    );
}

/**
 * The hand-in itself: the typed answer, the attached files and the plan's guide. A blind plan reaches this page
 * with `work` already stating the anonymity, so there is no author identifier here to hide — only the server's own
 * label, which is all `PeerReviewReader` can produce.
 */
function WorkPanel({ review }: { review: PeerReview }) {
    return (
        <section aria-label="Work under review" className="assessment-panel space-y-3">
            <h2 className="text-xl font-semibold tracking-tight">Work under review</h2>
            <p className="text-[13px] font-medium text-ink-800">{review.work}</p>
            {review.body ? (
                <p className="rounded-xl border border-ink-100 p-3.5 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-700">
                    {review.body}
                </p>
            ) : (
                <p className="text-[13px] text-ink-500">This hand-in has no typed answer, only its files.</p>
            )}
            {review.files.length > 0 && (
                <>
                    <h3 className="text-sm font-semibold text-ink-800">Attached files</h3>
                    <AttachmentList files={review.files} />
                </>
            )}
            {review.rubric?.guide ? (
                <>
                    <h3 className="text-sm font-semibold text-ink-800">Review guide</h3>
                    <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                        {review.rubric.guide}
                    </p>
                </>
            ) : null}
            {review.blind && (
                <Note tone="sky">
                    This work reached you anonymously. The author reads it back under the name {review.alias} alone,
                    and only once the reviewing window has closed.
                </Note>
            )}
        </section>
    );
}

/** The write. Points on a scored rubric come from the levels and are never typed, so only one shape is posted. */
function WritingPanel({ review }: { review: PeerReview }) {
    return (
        <section aria-label="Write your review" className="assessment-panel space-y-4">
            <h2 className="text-xl font-semibold tracking-tight">Write your review</h2>
            <p className="text-[13px] leading-relaxed text-ink-500">
                A peer review is advice the author reads; it never reaches their record on its own. Once sent it
                stands, so read the work before you write.
            </p>
            <PeerReviewForm review={review} />
            <h3 className="text-sm font-semibold text-ink-800">Cannot take this booking?</h3>
            <p className="text-[13px] leading-relaxed text-ink-500">
                Standing down is recorded as a decline rather than a silence, and your lecturer sees the difference.
            </p>
            <Post
                url={review.decline}
                button="Decline this review"
                variant="outline"
            />
        </section>
    );
}

/** A booking with nothing left in it. `stateLabel` is the enum's own word, so no second state copy appears here. */
function ClosedPanel({ review }: { review: PeerReview }) {
    return (
        <section aria-label="Review closed" className="assessment-panel space-y-3">
            <h2 className="text-xl font-semibold tracking-tight">Nothing left to write</h2>
            <p className="text-[13px] text-ink-600">
                This booking reads <Badge tone="slate">{review.stateLabel}</Badge>.
            </p>
            <Note tone="sky">
                This desk no longer accepts a review. Ask your lecturer to pair you again if the booking should
                still be open.
            </Note>
        </section>
    );
}

/** One booked pairing: read the work, write the review, or read back what was already sent. */
export default function PeerReviewDesk({ review }: { review: PeerReview }) {
    const written = review.review !== null;

    return (
        <AssessmentWorkspace>
            <Head title="Peer review" />
            <header className="space-y-3 border-b pb-5">
                <p>Peer review</p>
                <h1 className="text-3xl font-semibold tracking-tight">{review.title}</h1>
                <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                    {review.code !== '' && (
                        <span>{review.code}</span>
                    )}
                    <Badge tone={review.write ? 'amber' : 'slate'}>{review.stateLabel}</Badge>
                    <span>Reviewed as {review.alias}</span>
                </p>
            </header>
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <WorkPanel review={review} />
                <div className="grid min-w-0 gap-5">
                    {review.write && <WritingPanel review={review} />}
                    {!review.write && written && <PeerReviewRecord review={review} />}
                    {!review.write && !written && <ClosedPanel review={review} />}
                </div>
            </div>
        </AssessmentWorkspace>
    );
}
