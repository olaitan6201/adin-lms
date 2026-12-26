import { Form } from '@inertiajs/react';
import { useId } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { Authoring, Entry, Outcome } from './catalogueTypes';

type Props = {
    authoring: Authoring;
    entries: Entry[];
    courseOutcomes: Outcome[];
    programmeOutcomes: Outcome[];
};

function courseLabel(outcome: Outcome, entries: Entry[]) {
    const code = entries.find((entry) => entry.id === outcome.curriculum_course_id)?.code ?? 'Course';

    return `${code} · ${outcome.statement}`;
}

/**
 * Records that a course outcome of this version serves a programme promise.
 *
 * Both ends are chosen from what the version already carries, and the door refuses a pair that straddles versions
 * or is already mapped, which is what the desk shows when it answers.
 */
export function OutcomeMappingForm({ authoring, entries, courseOutcomes, programmeOutcomes }: Props) {
    const id = useId();
    const door = authoring.mappings;

    if (door === null || courseOutcomes.length === 0 || programmeOutcomes.length === 0) {
        return null;
    }

    return (
        <Form
            action={door}
            method="post"
            options={{ preserveScroll: true }}
            className="grid gap-3"
        >
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <div className="grid min-w-0 gap-3 sm:grid-cols-2">
                        <Field data-invalid={errors.course_outcome_id ? true : undefined}>
                            <FieldLabel htmlFor={`${id}-course`}>Course outcome</FieldLabel>
                            <NativeSelect
                                required
                                id={`${id}-course`}
                                name="course_outcome_id"
                                defaultValue=""
                                aria-invalid={errors.course_outcome_id ? true : undefined}
                            >
                                <NativeSelectOption value="">Select a course outcome</NativeSelectOption>
                                {courseOutcomes.map((outcome) => (
                                    <NativeSelectOption key={outcome.id} value={outcome.id}>
                                        {courseLabel(outcome, entries)}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                            {errors.course_outcome_id && <FieldError>{errors.course_outcome_id}</FieldError>}
                        </Field>
                        <Field data-invalid={errors.programme_outcome_id ? true : undefined}>
                            <FieldLabel htmlFor={`${id}-programme`}>Programme promise</FieldLabel>
                            <NativeSelect
                                required
                                id={`${id}-programme`}
                                name="programme_outcome_id"
                                defaultValue=""
                                aria-invalid={errors.programme_outcome_id ? true : undefined}
                            >
                                <NativeSelectOption value="">Select a programme promise</NativeSelectOption>
                                {programmeOutcomes.map((outcome, index) => (
                                    <NativeSelectOption key={outcome.id} value={outcome.id}>
                                        {`PO${index + 1} · ${outcome.statement}`}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                            {errors.programme_outcome_id && <FieldError>{errors.programme_outcome_id}</FieldError>}
                        </Field>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" size="sm" disabled={processing}>
                            {processing ? 'Saving…' : 'Record mapping'}
                        </Button>
                        <FieldDescription role="status" className="text-sm text-ink-600">
                            {recentlySuccessful ? 'Mapping recorded.' : ''}
                        </FieldDescription>
                    </div>
                </FormFeedback>
            )}
        </Form>
    );
}
