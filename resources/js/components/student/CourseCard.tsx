import { Icon } from '@/components/icons/Icon';
import { Meter } from '@/components/learning/Parts';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type { StudentCourseCard } from '@/types/student/courses';

type NextStep = {
    icon: string;
    text: string;
};

/** A course with no allocated lecturer keeps the mode alone on the meta line, separator included. */
function metaLine(course: StudentCourseCard): string | null {
    if (course.lecturer === null) {
        return course.mode;
    }

    if (course.mode === null) {
        return course.lecturer;
    }

    return `${course.lecturer} · ${course.mode}`;
}

/** `target` marks the next lesson; a finished register reads `check` so the glyph does not contradict its own words. */
function nextStep(course: StudentCourseCard): NextStep | null {
    if (course.nextLesson !== null) {
        return {
            icon: 'target',
            text: `Next: ${course.nextLesson}`,
        };
    }

    if (course.lessonsTotal === 0) {
        return null;
    }

    return {
        icon: 'check',
        text: 'All lessons complete',
    };
}

function lessonsLabel(course: StudentCourseCard): string {
    return `${course.lessonsCompleted} / ${course.lessonsTotal} lessons completed`;
}

/** The card is an `article` rather than `Card` so the prototype's single padding box and flex column survive. */
export function CourseCard({ course }: { course: StudentCourseCard }) {
    const meta = metaLine(course);
    const next = nextStep(course);

    return (
        <article className="card card-pad flex flex-col gap-4 min-w-0">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-mono text-[11.5px] font-medium text-ink-500">{course.code}</p>
                    <h2 className="mt-0.5 text-[15px] font-semibold leading-snug text-ink-900">{course.title}</h2>
                    {meta !== null && (
                        <p className="mt-1 text-[12.5px] text-ink-500">{meta}</p>
                    )}
                </div>
                {course.mode !== null && (
                    <Badge tone="slate">{course.mode}</Badge>
                )}
            </div>
            {course.lessonsTotal > 0 && (
                <Meter
                    value={course.progress}
                    label={lessonsLabel(course)}
                    showValue
                />
            )}
            <div className="flex items-center justify-between gap-3 border-t border-ink-100 pt-3">
                {next !== null && (
                    <span className="flex min-w-0 items-center gap-2 text-[12.5px] text-ink-500">
                        <Icon
                            name={next.icon}
                            className="h-4 w-4 shrink-0 text-brand-600"
                        />
                        <span className="truncate">{next.text}</span>
                    </span>
                )}
                <Action
                    size="sm"
                    variant="primary"
                    href={course.href}
                    aria-label={`Continue ${course.code}`}
                >
                    Continue
                </Action>
            </div>
        </article>
    );
}
