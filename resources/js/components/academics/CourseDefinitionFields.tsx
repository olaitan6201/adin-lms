import { useId } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { Choice } from './RecordForm';
import type { CatalogueCourse } from './academicCoreTypes';

const semesters: Choice[] = [
    { id: '1', name: 'Semester 1' },
    { id: '2', name: 'Semester 2' },
];

export function CourseDefinitionFields({ entry, levels, editable, errors = {} }: {
    entry: CatalogueCourse;
    levels: Choice[];
    editable: boolean;
    errors?: Record<string, string>;
}) {
    const prerequisites = entry.prerequisite_names.map((name) => ({ id: name, name }));
    const options = prerequisites.length === 0 ? [{ id: '', name: 'None' }] : prerequisites;

    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
                <ReadOnlyField
                    label="Course code"
                    value={entry.code}
                />
                <NumberField
                    label="Credit units"
                    name="credits"
                    value={entry.units ?? ''}
                    disabled={!editable}
                    error={errors.credits}
                />
                <SelectField
                    label="Level"
                    name="level_id"
                    value={entry.level_id}
                    options={levels}
                    disabled={!editable}
                    placeholder="Not placed"
                    error={errors.level_id}
                />
                <SelectField
                    label="Semester"
                    name="semester_position"
                    value={entry.semester === null ? null : String(entry.semester)}
                    options={semesters}
                    disabled={!editable}
                    placeholder="Not placed"
                    error={errors.semester_position}
                />
            </div>
            <DescriptionField
                value={entry.description ?? ''}
                disabled={!editable}
                error={errors.description}
            />
            <SelectField
                label="Prerequisites"
                value={entry.prerequisite_names[0] ?? null}
                options={options}
                disabled
            />
            <LearningOutcomes outcomes={entry.learning_outcomes} />
            <Note tone="sky">
                Changing a published course definition creates a new curriculum version. Existing
                offerings and results keep the version they were created under.
            </Note>
        </div>
    );
}

function ReadOnlyField({ label, value }: { label: string; value: string }) {
    const id = useId();

    return (
        <Field>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                value={value}
                readOnly
            />
        </Field>
    );
}

function NumberField({ label, name, value, disabled, error }: {
    label: string;
    name: string;
    value: string;
    disabled: boolean;
    error?: string;
}) {
    const id = useId();

    return (
        <Field>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                name={name}
                type="number"
                min={0}
                step="any"
                defaultValue={value}
                disabled={disabled}
                aria-invalid={error ? true : undefined}
            />
            <FieldError role={undefined}>{error}</FieldError>
        </Field>
    );
}

function SelectField({ label, name, value, options, disabled, placeholder, error }: {
    label: string;
    name?: string;
    value: string | null;
    options: Choice[];
    disabled: boolean;
    placeholder?: string;
    error?: string;
}) {
    const id = useId();

    return (
        <Field className="min-w-0 [&>[data-slot=native-select-wrapper]]:w-full">
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <NativeSelect
                id={id}
                name={name}
                defaultValue={value ?? ''}
                disabled={disabled}
                aria-invalid={error ? true : undefined}
            >
                {value === null && placeholder && (
                    <NativeSelectOption value="">{placeholder}</NativeSelectOption>
                )}
                {options.map((option) => (
                    <NativeSelectOption
                        key={option.id}
                        value={option.id}
                    >
                        {option.name}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
            <FieldError role={undefined}>{error}</FieldError>
        </Field>
    );
}

function DescriptionField({ value, disabled, error }: {
    value: string;
    disabled: boolean;
    error?: string;
}) {
    const id = useId();

    return (
        <Field>
            <FieldLabel htmlFor={id}>Description</FieldLabel>
            <Textarea
                id={id}
                name="description"
                defaultValue={value}
                disabled={disabled}
                aria-invalid={error ? true : undefined}
            />
            <FieldError role={undefined}>{error}</FieldError>
        </Field>
    );
}

function LearningOutcomes({ outcomes }: { outcomes: string[] }) {
    return (
        <section className="rounded-xl border border-ink-100 p-4">
            <p className="text-[13px] font-semibold text-ink-800">Learning outcomes</p>
            {outcomes.length === 0 ? (
                <p className="mt-2 text-[13px] text-ink-500">No learning outcomes recorded.</p>
            ) : (
                <ul className="mt-2 space-y-1.5">
                    {outcomes.map((outcome) => (
                        <li
                            key={outcome}
                            className="flex gap-2 text-[13px] text-ink-600"
                        >
                            <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" />
                            {outcome}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
