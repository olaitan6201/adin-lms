import { useId } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { Choice } from './RecordForm';
import type { Entry } from './catalogueTypes';

type ScalarProps = {
    id: string;
    label: string;
    name: string;
    defaultValue: string | number;
    error?: string;
    hint?: string;
    inputMode?: 'decimal' | 'numeric';
    maxLength?: number;
};

function Scalar({ id, label, name, defaultValue, error, hint, inputMode, maxLength }: ScalarProps) {
    const describedBy = hint ? `${id}-hint` : undefined;

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                name={name}
                defaultValue={defaultValue}
                inputMode={inputMode}
                maxLength={maxLength}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy}
            />
            {hint && (
                <FieldDescription id={`${id}-hint`}>{hint}</FieldDescription>
            )}
            {error && <FieldError>{error}</FieldError>}
        </Field>
    );
}

/**
 * The short fields of an entry, each one the door's own name.
 *
 * Credits and semester position are text and number inputs rather than steppers because the door validates a
 * decimal and a range: a spinner invites a value the request will refuse.
 */
export function EntryScalars({ entry, levels, errors }: {
    entry?: Entry;
    levels: Choice[];
    errors: Record<string, string>;
}) {
    const id = useId();

    return (
        <div className="grid min-w-0 gap-4 sm:grid-cols-2">
            <Scalar
                id={`${id}-title`}
                label="Title"
                name="title"
                error={errors.title}
                maxLength={191}
                defaultValue={entry?.title ?? ''}
            />
            <Scalar
                id={`${id}-credits`}
                label="Credits"
                name="credits"
                error={errors.credits}
                inputMode="decimal"
                hint="Points this course carries."
                defaultValue={entry?.credits ?? ''}
            />
            <Scalar
                id={`${id}-semester`}
                label="Semester position"
                name="semester_position"
                error={errors.semester_position}
                inputMode="numeric"
                hint="Between 1 and 99."
                defaultValue={entry?.semester_position ?? ''}
            />
            <Field data-invalid={errors.level_id ? true : undefined}>
                <FieldLabel htmlFor={`${id}-level`}>Academic level</FieldLabel>
                <NativeSelect
                    id={`${id}-level`}
                    name="level_id"
                    defaultValue={entry?.level_id ?? ''}
                    aria-invalid={errors.level_id ? true : undefined}
                >
                    <NativeSelectOption value="">Select a level</NativeSelectOption>
                    {levels.map((level) => (
                        <NativeSelectOption key={level.id} value={level.id}>
                            {level.name}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
                {errors.level_id && <FieldError>{errors.level_id}</FieldError>}
            </Field>
            <Field data-invalid={errors.compulsory ? true : undefined}>
                <FieldLabel htmlFor={`${id}-compulsory`}>Requirement</FieldLabel>
                <NativeSelect
                    id={`${id}-compulsory`}
                    name="compulsory"
                    defaultValue={entry?.compulsory ? '1' : '0'}
                    aria-invalid={errors.compulsory ? true : undefined}
                >
                    <NativeSelectOption value="1">Compulsory</NativeSelectOption>
                    <NativeSelectOption value="0">Elective</NativeSelectOption>
                </NativeSelect>
                <FieldDescription>How the course counts toward the award.</FieldDescription>
                {errors.compulsory && <FieldError>{errors.compulsory}</FieldError>}
            </Field>
        </div>
    );
}
