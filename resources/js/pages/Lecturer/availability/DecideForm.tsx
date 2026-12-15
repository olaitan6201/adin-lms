import { Form } from '@inertiajs/react';
import { ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Label } from '@/components/ui/label';
import type { DeskDecision } from '@/types/lecturer/availability';
import { decisionNoteMax } from '@/types/lecturer/availability';

/**
 * The four answers `DecideBookingRequest` accepts, in the words a lecturer reads. `cancelled` is absent
 * because a staff member cannot cancel a learner's seat: they decline the ask or take the whole time down.
 */
const ANSWERS: Record<DeskDecision, string> = {
    completed: 'Mark completed',
    confirmed: 'Accept',
    declined: 'Decline',
    no_show: 'Record no show',
};

const GUIDE = 'The learner is told the outcome and any note you leave goes with it.';

type Props = {
    /** `BookingResource::decideUrl` for this booking, already scoped to the slot this desk owns. */
    decideUrl: string;
    answers: readonly DeskDecision[];
};

/**
 * One answer form. Each button carries its own `state`, so the write sent is the button pressed rather than a
 * client-side guess, and the note is the only field typed. `FormFeedback` raises the field errors the request
 * returns, and a disabled button while processing means a second press cannot answer the ask twice.
 */
export function DecideForm({ answers, decideUrl }: Props) {
    return (
        <Form
            action={decideUrl}
            className="grid min-w-0 gap-3"
            method="post"
        >
            {({ errors, processing }) => (
                <FormFeedback errors={errors}>
                    <p className="text-[13px] text-ink-500">{GUIDE}</p>
                    <Label className="grid min-w-0 gap-1.5 leading-normal">
                        Note for the learner (optional)
                        <ValidatedTextarea
                            maxLength={decisionNoteMax}
                            name="note"
                            rows={2}
                        />
                    </Label>
                    <span className="flex flex-wrap gap-2">
                        {answers.map((answer) => (
                            <button
                                className="btn btn-sm btn-outline"
                                disabled={processing}
                                key={answer}
                                name="state"
                                type="submit"
                                value={answer}
                            >
                                {ANSWERS[answer]}
                            </button>
                        ))}
                    </span>
                    <p
                        aria-live="polite"
                        className="text-[13px] text-ink-500"
                    >
                        {processing ? 'Answering…' : ''}
                    </p>
                </FormFeedback>
            )}
        </Form>
    );
}
