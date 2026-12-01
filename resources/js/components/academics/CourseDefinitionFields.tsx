import { useId } from 'react';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { CatalogueCourse } from './academicCoreTypes';

export function CourseDefinitionFields({ entry }: { entry: CatalogueCourse }) {
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
                <ReadOnlyField
                    label="Course code"
                    value={entry.code}
                />
                <ReadOnlyField
                    label="Credit units"
                    value={entry.units ?? ''}
                />
                <ReadOnlyField
                    label="Level"
                    value={entry.level ? `Level ${entry.level}` : 'Not placed'}
                />
                <ReadOnlyField
                    label="Semester"
                    value={entry.semester === null ? 'Not placed' : `Semester ${entry.semester}`}
                />
            </div>
            <ReadOnlyText
                label="Description"
                value={entry.description ?? ''}
            />
            <ReadOnlyField
                label="Prerequisites"
                value={entry.prerequisite ?? 'None'}
            />
            <LearningOutcomes outcomes={entry.learning_outcomes} />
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

function ReadOnlyText({ label, value }: { label: string; value: string }) {
    const id = useId();

    return (
        <Field>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Textarea
                id={id}
                value={value}
                readOnly
            />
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
