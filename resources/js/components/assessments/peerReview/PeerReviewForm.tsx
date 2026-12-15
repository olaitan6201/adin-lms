import { NativeSelectOption } from '@/components/ui/native-select';
import { ValidatedSelect, ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { Field } from '@/components/assessments/Fields';
import { Label } from '@/components/ui/label';
import { Post } from '@/components/assessments/Post';
import type { PeerReview, PeerReviewCriterion } from '@/types/assessments/peerReviewDesk';

/** The caps `PeerReviewSubmitRequest` enforces, stated so a reviewer learns them before a write is refused. */
const COMMENT_MAX = 8000;
const CRITERION_FEEDBACK_MAX = 6000;

/**
 * One criterion, in the field names the request validates: the criterion id rides hidden so a level cannot be
 * attributed to the wrong criterion, and the level is chosen by id alone — the points follow on the server.
 */
function CriterionFields({ criterion, position }: {
    criterion: PeerReviewCriterion;
    position: number;
}) {
    const levelName = `selections[${position}][level]`;
    const feedbackName = `selections[${position}][feedback]`;

    return (
        <fieldset className="grid min-w-0 gap-4 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">{criterion.title}</legend>
            {criterion.description && (
                <p className="text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                    {criterion.description}
                </p>
            )}
            <input
                type="hidden"
                name={`selections[${position}][criterion]`}
                value={criterion.id}
            />
            <Label className="grid min-w-0 gap-2 leading-normal">
                Performance level
                <ValidatedSelect
                    name={levelName}
                    required
                    defaultValue=""
                >
                    <NativeSelectOption
                        value=""
                        disabled
                    >
                        Select a level
                    </NativeSelectOption>
                    {criterion.levels.map((level) => (
                        <NativeSelectOption
                            key={level.id}
                            value={level.id}
                        >
                            {level.label} · {level.points} points
                            {level.description ? ` — ${level.description}` : ''}
                        </NativeSelectOption>
                    ))}
                </ValidatedSelect>
            </Label>
            <Label className="grid min-w-0 gap-2 leading-normal">
                Feedback on this criterion
                <ValidatedTextarea
                    name={feedbackName}
                    maxLength={CRITERION_FEEDBACK_MAX}
                />
            </Label>
        </fieldset>
    );
}

/** The scored shape: every criterion of the item's own rubric, because the request derives the points from them. */
function RubricChoices({ criteria }: { criteria: readonly PeerReviewCriterion[] }) {
    return (
        <>
            {criteria.map((criterion, position) => (
                <CriterionFields
                    key={criterion.id}
                    criterion={criterion}
                    position={position}
                />
            ))}
        </>
    );
}

/** The unscored shape: one total, asked only when the item has no criteria to choose levels from. */
function TotalPoints({ maximum }: { maximum: string }) {
    return (
        <Field
            label={`Points for this work (out of ${maximum})`}
            name="points"
            type="number"
        />
    );
}

/**
 * The write. A rubric item and an item without one are never both on the page, because the request refuses a
 * total it did not ask for and a rubric review that sends one. Server refusals land in the form's own summary.
 */
export function PeerReviewForm({ review }: { review: PeerReview }) {
    const criteria = review.rubric?.criteria ?? [];
    const scored = criteria.length > 0;

    return (
        <Post
            url={review.submit}
            button="Send your review"
        >
            {scored ? <RubricChoices criteria={criteria} /> : <TotalPoints maximum={review.maximum} />}
            <Label className="grid min-w-0 gap-2 leading-normal">
                Review comment
                <ValidatedTextarea
                    name="comment"
                    required
                    maxLength={COMMENT_MAX}
                />
            </Label>
        </Post>
    );
}
