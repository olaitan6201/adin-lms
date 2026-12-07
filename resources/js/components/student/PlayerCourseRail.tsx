import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icons/Icon';
import { Meter } from '@/components/learning/Parts';
import { Card } from '@/components/ui/layout/Card';
import type { Lesson } from '@/components/learning/contracts';
import type { StudentPlayerMeter } from '@/types/student/course-player';

type RailState = {
    label: string;
    chip: string;
    icon: string;
};

/**
 * The row state is read off the released rows only, in this order: a lesson the learner may not open is
 * never "available", a finished lesson stays "completed" while it is being re-read, and only the lesson on
 * screen is "in progress". Nothing here re-decides a lock, a release or a completion.
 */
function railState(lesson: Lesson, currentId: string | null): RailState {
    if (lesson.locked) {
        return { label: 'Locked', chip: 'bg-ink-100 text-ink-500', icon: 'lock' };
    }

    if (lesson.completed_at !== null) {
        return { label: 'Completed', chip: 'bg-brand-100 text-brand-700', icon: 'check' };
    }

    if (lesson.id === currentId) {
        return { label: 'In progress', chip: 'bg-brand-600 text-white', icon: 'play' };
    }

    return { label: 'Available', chip: 'bg-white text-ink-500 ring-1 ring-ink-200', icon: 'document' };
}

/** The open row is a link to itself so the rail keeps one tab stop per lesson; `data-current` marks the read. */
function RailRow({ href, lesson, state, current }: {
    href: string;
    lesson: Lesson;
    state: RailState;
    current: boolean;
}) {
    return (
        <li>
            <Link
                href={href}
                data-current={current ? 'true' : undefined}
                aria-current={current ? 'true' : undefined}
                className={`flex w-full items-start gap-3 border-l-2 px-4 py-3 text-left transition-colors ${
                    current ? 'border-brand-500 bg-ink-50' : 'border-transparent hover:bg-ink-50/70'
                }`}
            >
                <span className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md ${state.chip}`}>
                    <Icon name={state.icon} className="h-3.5 w-3.5" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-[11px] font-semibold uppercase tracking-wider text-ink-500">
                        Lesson {lesson.position}
                    </span>
                    <span className="mt-0.5 block text-[13px] font-medium leading-snug text-ink-800">
                        {lesson.title}
                    </span>
                    <span className="mt-1 block text-[11.5px] text-ink-500">{state.label}</span>
                </span>
            </Link>
        </li>
    );
}

/** The bounded lesson list the design system allows: links in course order, no filter and no search. */
export function PlayerCourseRail({ base, lessons, currentId }: {
    base: string;
    lessons: Lesson[];
    currentId: string | null;
}) {
    const completed = lessons.filter((lesson) => lesson.completed_at !== null).length;

    return (
        <nav className="card overflow-hidden min-w-0" aria-label="Course content">
            <div className="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
                <h2 className="text-[13px] font-semibold text-ink-900">Course content</h2>
                <span className="text-[11.5px] text-ink-500">
                    {completed} of {lessons.length} lessons
                </span>
            </div>
            <ul className="divide-y divide-ink-50">
                {lessons.map((lesson) => (
                    <RailRow
                        key={lesson.id}
                        href={`${base}?lesson=${lesson.id}#lesson-${lesson.id}`}
                        lesson={lesson}
                        state={railState(lesson, currentId)}
                        current={lesson.id === currentId}
                    />
                ))}
            </ul>
        </nav>
    );
}

/** A line the server could not measure is absent from `meters`, so an empty list means no card at all. */
export function PlayerCourseProgress({ meters }: { meters: StudentPlayerMeter[] }) {
    if (meters.length === 0) {
        return null;
    }

    return (
        <Card title="Course progress">
            <div className="space-y-3">
                {meters.map((meter) => (
                    <div key={meter.label} className="space-y-1">
                        <Meter
                            value={meter.value}
                            label={meter.label}
                            showValue
                        />
                        {meter.caption !== '' && <p className="text-[11.5px] text-ink-500">{meter.caption}</p>}
                    </div>
                ))}
            </div>
        </Card>
    );
}
