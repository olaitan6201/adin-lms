import { useId, useState } from 'react';
import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { ValidatedInput } from '@/components/assessments/ValidatedFields';
import {
    localValue,
    postedInstant,
    type ExamWindowBounds,
} from '@/components/assessments/exams/localClock';
import {
    maxPeerReviewers,
    peerInfluenceLabels,
    type PeerInfluence,
    type PeerReviewPlan,
} from '@/types/assessments/peerReviews';

const influences: PeerInfluence[] = ['advisory', 'weighted'];

type MomentProps = {
    change: (value: string) => void;
    error?: string;
    id: string;
    label: string;
    value: string;
};

/** One end of the review window, said on the reader's clock. */
function Moment({ change, error, id, label, value }: MomentProps) {
    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                aria-describedby={error ? `${id}-error` : undefined}
                aria-invalid={error ? true : undefined}
                id={id}
                type="datetime-local"
                value={value}
                onChange={(event) => change(event.target.value)}
            />
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}

type Props = {
    action: string;
    plan: PeerReviewPlan;
};

/**
 * The plan the desk posts to assignments.peer-reviews.configure. The visible window fields carry wall times and
 * the hidden ones post ISO instants, which the server reads back in its own zone. Turning peer review off is a
 * complete answer: the server drops the rest of the plan, so the fields below the switch are simply left alone.
 */
export function PeerReviewPlanForm({ action, plan }: Props) {
    const clock = useId();
    const [bounds, setBounds] = useState<ExamWindowBounds>(() => ({
        closes: localValue(plan.closes_at ?? ''),
        opens: localValue(plan.opens_at ?? ''),
    }));

    function openAt(value: string) {
        setBounds({ closes: bounds.closes, opens: value });
    }

    function closeAt(value: string) {
        setBounds({ closes: value, opens: bounds.opens });
    }

    return (
        <Form
            action={action}
            className="grid min-w-0 gap-4"
            method="post"
            options={{ preserveScroll: true }}
        >
            {({ errors, processing }) => (
                <FormFeedback errors={errors}>
                    <Label className="flex items-start gap-3 leading-normal">
                        <input name="peer_review_enabled" type="hidden" value="0" />
                        <Checkbox
                            className="mt-0.5"
                            defaultChecked={plan.enabled}
                            name="peer_review_enabled"
                            value="1"
                        />
                        Enable peer review for this assignment
                    </Label>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Reviewers per script
                        <ValidatedInput
                            defaultValue={String(plan.reviewers)}
                            max={maxPeerReviewers}
                            min={1}
                            name="peer_review_reviewers"
                            type="number"
                        />
                    </Label>
                    <Label className="flex items-start gap-3 leading-normal">
                        <input name="peer_review_blind" type="hidden" value="0" />
                        <Checkbox
                            className="mt-0.5"
                            defaultChecked={plan.blind}
                            name="peer_review_blind"
                            value="1"
                        />
                        Anonymous reviewers
                    </Label>
                    <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                        <legend className="px-1 text-base font-semibold">Review window</legend>
                        <div className="grid gap-3 md:grid-cols-2">
                            <Moment
                                change={openAt}
                                error={errors.peer_review_opens_at}
                                id={`${clock}-opens`}
                                label="Reviews open"
                                value={bounds.opens}
                            />
                            <Moment
                                change={closeAt}
                                error={errors.peer_review_closes_at}
                                id={`${clock}-closes`}
                                label="Reviews close"
                                value={bounds.closes}
                            />
                        </div>
                        <input name="peer_review_opens_at" type="hidden" value={postedInstant(bounds.opens)} />
                        <input name="peer_review_closes_at" type="hidden" value={postedInstant(bounds.closes)} />
                    </fieldset>
                    <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                        <legend className="px-1 text-base font-semibold">What a peer score may do</legend>
                        {influences.map((influence) => (
                            <Label key={influence} className="flex items-center gap-3 leading-normal">
                                <input
                                    defaultChecked={plan.influence === influence}
                                    name="peer_review_influence"
                                    type="radio"
                                    value={influence}
                                />
                                {peerInfluenceLabels[influence]}
                            </Label>
                        ))}
                        <Label className="grid min-w-0 gap-2 leading-normal">
                            Weight offered to the marker (%)
                            <ValidatedInput
                                defaultValue={String(plan.weight)}
                                max={100}
                                min={0}
                                name="peer_review_weight"
                                type="number"
                            />
                        </Label>
                    </fieldset>
                    <Button disabled={processing} type="submit">
                        {processing ? 'Saving…' : 'Save review plan'}
                    </Button>
                </FormFeedback>
            )}
        </Form>
    );
}
