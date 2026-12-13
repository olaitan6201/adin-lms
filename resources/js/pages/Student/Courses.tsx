import type { ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import { CourseCard } from '@/components/student/CourseCard';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { LessonChecklist } from '@/components/student/LessonChecklist';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { StudentCourseCard, StudentCoursesData } from '@/types/student/courses';

/** The contract declares the checklist inline, so the page derives the same shape instead of restating it. */
type StudentChecklist = NonNullable<StudentCoursesData['checklist']>;

const CHECKLIST_NOTE = 'A lesson opens when the lecturer publishes it. Saving a lesson for offline use keeps it on your device until you remove it.';
const REGISTER_EMPTY_TITLE = 'You have no registered courses this semester';
const REGISTER_EMPTY_BODY = 'Registration is recorded by your faculty. A course, its lessons and your progress appear here once your registration exists.';

/** A destination the server could not compute means the control is absent, never disabled. */
function headerActions(downloadsHref: string | null, timetableHref: string | null): ReactNode[] | undefined {
    const actions: ReactNode[] = [];

    if (downloadsHref !== null) {
        actions.push(
            <Action
                key="downloads"
                icon="download"
                href={downloadsHref}
            >
                Downloads
            </Action>,
        );
    }

    if (timetableHref !== null) {
        actions.push(
            <Action
                key="timetable"
                icon="calendar"
                href={timetableHref}
            >
                Timetable
            </Action>,
        );
    }

    if (actions.length === 0) {
        return undefined;
    }

    return actions;
}

/** An empty register swaps the grid for the honest card; the grid never wraps a lone placeholder. */
function registerBody(registered: readonly StudentCourseCard[]) {
    if (registered.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    icon="book"
                    title={REGISTER_EMPTY_TITLE}
                    description={REGISTER_EMPTY_BODY}
                />
            </Card>
        );
    }

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {registered.map((course) => (
                <CourseCard
                    key={course.id}
                    course={course}
                />
            ))}
        </div>
    );
}

/** The checklist follows the chosen course, so the reference travels in the URL and survives a reload. */
function chooseCourse(option: ReferenceOption | null) {
    if (option === null) {
        return;
    }

    router.get(window.location.pathname, { course: option.value }, { preserveScroll: true });
}

/** A single-course learner has nothing to switch between, and a lookup that is not mounted means no control. */
function coursePicker(
    optionsHref: string | null,
    checklist: StudentChecklist,
    registered: readonly StudentCourseCard[],
): ReactNode | undefined {
    if (optionsHref === null || registered.length < 2) {
        return undefined;
    }

    const shown = registered.find((course) => course.id === checklist.id) ?? null;

    return (
        <SearchableSelect
            compact
            href={optionsHref}
            name="course"
            label="Switch course"
            initialValue={checklist.id}
            initialLabel={shown === null ? checklist.code : `${shown.code} · ${shown.title}`}
            onSelect={chooseCourse}
        />
    );
}

/** The card follows the switched course and keeps its empty body, so the switcher never disappears on the learner. */
function checklistCard(
    checklist: StudentChecklist | null,
    optionsHref: string | null,
    registered: readonly StudentCourseCard[],
) {
    if (checklist === null) {
        return null;
    }

    return (
        <LessonChecklist
            code={checklist.code}
            rows={checklist.rows}
            picker={coursePicker(optionsHref, checklist, registered)}
        />
    );
}

export default function Courses({ courses }: { courses: StudentCoursesData }) {
    const { checklist, courseOptionsHref, courses: registered, description, downloadsHref, timetableHref } = courses;

    return (
        <main>
            <Head title="My courses" />
            <PageHeader
                eyebrow="Learning"
                title="My courses"
                description={description}
                actions={headerActions(downloadsHref, timetableHref)}
            />
            <div className="space-y-5">
                {registerBody(registered)}
                {checklistCard(checklist, courseOptionsHref, registered)}
                <Note tone="sky">
                    {CHECKLIST_NOTE}
                </Note>
            </div>
        </main>
    );
}
