import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import type { LecturerCourseRow } from '@/types/lecturer/overview';

type Props = {
    title: string;
    description: string;
    actionLabel: string;
    courses: LecturerCourseRow[];
    hrefOf: (course: LecturerCourseRow) => string;
    close: () => void;
};

/** Chooses the course a header action works on, then opens that course's desk. */
export function CourseActionDialog({
    title,
    description,
    actionLabel,
    courses,
    hrefOf,
    close,
}: Props) {
    const [selected, setSelected] = useState('');

    function submit() {
        const course = courses.find((candidate) => candidate.id === selected);
        if (course === undefined) {
            return;
        }

        close();
        router.visit(hrefOf(course));
    }

    return (
        <Sheet
            open
            onOpenChange={(open) => {
                if (!open) {
                    close();
                }
            }}
        >
            <SheetContent className="learning-session-sheet" showCloseButton={false}>
                <div className="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <SheetTitle className="text-[15px] text-ink-900">{title}</SheetTitle>
                        <SheetDescription className="mt-0.5 text-[13px] text-ink-500">
                            {description}
                        </SheetDescription>
                    </div>
                    <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={close}
                        aria-label="Close panel"
                    >
                        Close
                    </button>
                </div>
                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" data-scroll>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium text-ink-700">Choose a course</legend>
                        {courses.map((course) => (
                            <label
                                key={course.id}
                                className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-ink-100 px-3 py-2.5 text-sm hover:border-brand-200"
                            >
                                <input
                                    type="radio"
                                    name="course-action"
                                    value={course.id}
                                    checked={selected === course.id}
                                    onChange={() => setSelected(course.id)}
                                    className="mt-0.5"
                                />
                                <span className="min-w-0">
                                    <span className="block truncate font-medium text-ink-800">
                                        {course.code} · {course.title}
                                    </span>
                                    {course.term && (
                                        <span className="block text-[12px] text-ink-500">{course.term}</span>
                                    )}
                                </span>
                            </label>
                        ))}
                    </fieldset>
                </div>
                <div className="flex flex-wrap justify-end gap-2 border-t border-ink-100 p-4">
                    <button
                        type="button"
                        className="btn btn-outline"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={submit}
                        disabled={selected === ''}
                    >
                        {actionLabel}
                    </button>
                </div>
            </SheetContent>
        </Sheet>
    );
}
