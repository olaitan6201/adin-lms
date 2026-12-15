import { CourseDisclosure } from '@/components/learning/CourseDisclosure';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { EntryForm } from './EntryForm';
import { useState } from 'react';
import { AvailabilityFields } from './AvailabilityFields';
import type { Choice, Lesson } from './contracts';
import { ManuscriptEditor } from './ManuscriptEditor';

/**
 * Who the desk is editing against. Two lecturers may teach one offering, so the form states the revision it
 * will post back and the person whose write it follows; a refused save names them again in its error.
 */
function savedByLine(lesson: Lesson) {
    if (lesson.last_edited_by) {
        return `Revision ${lesson.revision ?? 1}, last changed by ${lesson.last_edited_by}.`;
    }

    return `Revision ${lesson.revision ?? 1}, with no earlier editor recorded.`;
}

export function LessonForm({
    base,
    lesson,
    position,
    lessons,
    lessonKinds,
    quizzes,
    startOverview = false,
}: {
    base: string;
    lesson?: Lesson;
    position: number;
    lessons: Lesson[];
    lessonKinds: string[];
    quizzes: Choice[];
    startOverview?: boolean;
}) {
    const [order, setOrder] = useState(position);

    return (
        <CourseDisclosure defaultOpen={startOverview} label={lesson ? 'Edit lesson or publish' : 'Author a lesson'}>
            <EntryForm
                originalTimes={lesson}
                action={`${base}/lessons${lesson ? `/${lesson.id}` : ''}`}
                label="Save lesson"
            >
                {lesson && lesson.revision !== undefined && (
                    <div className="grid gap-1">
                        <input type="hidden" name="expected_revision" value={lesson.revision} />
                        <p className="text-xs text-ink-500">{savedByLine(lesson)}</p>
                    </div>
                )}
                <Label className="grid gap-2">
                    Title
                    <Input
                        name="title"
                        required
                        maxLength={191}
                        defaultValue={lesson?.title}
                    />
                </Label>
                <Label className="grid gap-2">
                    Order
                    <Input
                        type="number"
                        min="1"
                        name="position"
                        required
                        defaultValue={position}
                        onChange={(event) => setOrder(event.currentTarget.valueAsNumber)}
                    />
                </Label>
                <Label className="grid gap-2">
                    Planned length in minutes
                    <Input
                        type="number"
                        min="1"
                        max="1440"
                        name="duration_minutes"
                        defaultValue={lesson?.duration_minutes ?? ''}
                    />
                </Label>
                <Label className="grid gap-2">
                    Require completion of
                    <NativeSelect name="prerequisite_id" defaultValue={lesson?.prerequisite_id ?? ''}>
                        <NativeSelectOption value="">No prior lesson</NativeSelectOption>
                        {lessons
                            .filter((prior) => prior.id !== lesson?.id && prior.position < order)
                            .map((prior) => (
                                <NativeSelectOption key={prior.id} value={prior.id}>
                                    {prior.position}. {prior.title}
                                </NativeSelectOption>
                            ))}
                    </NativeSelect>
                </Label>
                <Label className="grid gap-2">
                    Organisation
                    <NativeSelect name="kind" defaultValue={lesson?.kind ?? (startOverview ? 'overview' : undefined)}>
                        {lessonKinds.map((k) => (
                            <NativeSelectOption key={k}>{k}</NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
                <ManuscriptEditor lesson={lesson} quizzes={quizzes} />
                <Label className="grid gap-2">
                    Publication
                    <NativeSelect name="published" defaultValue={lesson?.published ? '1' : '0'}>
                        <NativeSelectOption value="0">Draft</NativeSelectOption>
                        <NativeSelectOption value="1">Publish</NativeSelectOption>
                    </NativeSelect>
                </Label>
                <AvailabilityFields item={lesson} />
            </EntryForm>
        </CourseDisclosure>
    );
}
