import { useId } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { RecordField } from './RecordField';
import type { CatalogueCourse, CourseRevision } from './academicCoreTypes';

export function CourseDefinitionFields({ code, entry, latest, editable, errors = {} }: {
    code: string;
    entry: CatalogueCourse;
    latest: CourseRevision | null;
    editable: boolean;
    errors?: Record<string, string>;
}) {
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
                <ReadOnlyField
                    label="Course code"
                    value={code}
                />
                <RecordField
                    field={{
                        name: 'standard_units',
                        label: 'Credit units',
                        inputMode: 'decimal',
                        initial: latest ? String(latest.standard_units) : '0',
                        disabled: !editable,
                    }}
                    error={errors.standard_units}
                />
            </div>
            <RecordField
                field={{ name: 'title', label: 'Title', initial: latest?.title, disabled: !editable }}
                error={errors.title}
            />
            <RecordField
                field={{
                    name: 'description',
                    label: 'Description',
                    type: 'textarea',
                    initial: latest?.description ?? undefined,
                    disabled: !editable,
                }}
                error={errors.description}
            />
            <div className="grid grid-cols-2 gap-3">
                <ReadOnlyField
                    label="Level"
                    value={entry.level ?? 'Not placed'}
                />
                <ReadOnlyField
                    label="Semester"
                    value={entry.semester === null ? 'Not scheduled' : `Semester ${entry.semester}`}
                />
            </div>
            <ReadOnlyField
                label="Prerequisites"
                value={entry.prerequisite ?? 'None recorded'}
            />
            <LearningOutcomes value={latest?.learning_outcomes ?? null} />
            <Note tone="sky">
                Changing a course definition creates a new revision. Existing offerings and results keep the
                revision they were created under.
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

function LearningOutcomes({ value }: { value: string | null }) {
    const lines = (value ?? '')
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line.length > 0);

    return (
        <section className="rounded-xl border border-ink-100 p-4">
            <p className="text-[13px] font-semibold text-ink-800">Learning outcomes</p>
            {lines.length === 0 ? (
                <p className="mt-2 text-[13px] text-ink-500">No learning outcomes recorded.</p>
            ) : (
                <ul className="mt-2 space-y-1.5">
                    {lines.map((line) => (
                        <li
                            key={line}
                            className="flex gap-2 text-[13px] text-ink-600"
                        >
                            <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" />
                            {line}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
