import { Form } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Textarea } from '@/components/ui/textarea';

/** The ceiling OutcomeStatementRequest refuses above, counted here so the wall is not a surprise. */
const CEILING = 500;

type Props = {
    action: string;
    method: 'post' | 'patch';
    label: string;
    saved: string;
    initial?: string;
    onCancelled?: () => void;
};

/**
 * The one line a curriculum editor writes as an outcome, for whichever door is being used.
 *
 * A programme promise and a course outcome differ only in the path they are posted to, and both are the same
 * trimmed 500-character statement on the way in, so the desk keeps a single editor for them.
 */
export function OutcomeStatementForm({
    action,
    method,
    label,
    saved,
    initial = '',
    onCancelled,
}: Props) {
    const id = useId();
    const countId = `${id}-count`;
    const [draft, setDraft] = useState(initial);

    function cleared() {
        setDraft('');
    }

    return (
        <Form
            action={action}
            method={method}
            options={{ preserveScroll: true }}
            onSuccess={cleared}
            className="grid gap-2"
        >
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <Field data-invalid={errors.statement ? true : undefined}>
                        <FieldLabel htmlFor={`${id}-statement`}>{label}</FieldLabel>
                        <Textarea
                            id={`${id}-statement`}
                            name="statement"
                            rows={3}
                            required
                            value={draft}
                            aria-describedby={countId}
                            placeholder="On completing this, a learner can…"
                            onChange={(event) => setDraft(event.target.value)}
                        />
                        <FieldDescription id={countId}>
                            {`${draft.trim().length} of ${CEILING} characters`}
                        </FieldDescription>
                        {errors.statement && <FieldError>{errors.statement}</FieldError>}
                    </Field>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" size="sm" disabled={processing}>
                            {processing ? 'Saving…' : label}
                        </Button>
                        {onCancelled && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={onCancelled}
                            >
                                Cancel
                            </Button>
                        )}
                        <p role="status" className="text-sm text-ink-600">
                            {recentlySuccessful ? saved : ''}
                        </p>
                    </div>
                </FormFeedback>
            )}
        </Form>
    );
}
