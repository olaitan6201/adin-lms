import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { ClassPerformance } from '@/components/lecturer/ClassPerformance';
import { CourseActionDialog } from '@/components/lecturer/CourseActionDialog';
import { CourseRegister } from '@/components/lecturer/CourseRegister';
import { LecturerTiles } from '@/components/lecturer/LecturerTiles';
import { MarkingQueue } from '@/components/lecturer/MarkingQueue';
import { UpcomingSessions } from '@/components/lecturer/UpcomingSessions';
import { Columns } from '@/components/overview/OverviewParts';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { LecturerCourseRow, LecturerOverviewData } from '@/types/lecturer/overview';

type CourseAction = 'material' | 'assignment';

const ACTIONS: Record<CourseAction, {
    title: string;
    description: string;
    label: string;
    href: (course: LecturerCourseRow) => string;
}> = {
    material: {
        title: 'Upload material',
        description: 'Choose the course you want to add material to.',
        label: 'Open course content',
        href: (course) => course.learningHref,
    },
    assignment: {
        title: 'Create assignment',
        description: 'Choose the course the assignment belongs to.',
        label: 'Open assessments',
        href: (course) => course.assessmentHref,
    },
};

/** The header offers an action only when the lecturer teaches a course it can act on. */
function headerActions(hasCourses: boolean, open: (action: CourseAction) => void) {
    if (!hasCourses) {
        return undefined;
    }

    return (
        <>
            <Action icon="upload" onClick={() => open('material')}>
                Upload material
            </Action>
            <Action icon="plus" variant="primary" onClick={() => open('assignment')}>
                Create assignment
            </Action>
        </>
    );
}

export default function Overview({ overview }: { overview: LecturerOverviewData }) {
    const { greeting, description, links, tiles, courses, upcoming, marking, markingNew, performance } = overview;
    const [action, setAction] = useState<CourseAction | null>(null);
    const current = action === null ? null : ACTIONS[action];

    function open(next: CourseAction) {
        setAction(next);
    }

    function close() {
        setAction(null);
    }

    return (
        <main>
            <Head title="Dashboard" />
            <PageHeader
                eyebrow="Teaching"
                title={greeting}
                description={description}
                actions={headerActions(courses.length > 0, open)}
            />
            <div className="space-y-5">
                <LecturerTiles tiles={tiles} />
                <Columns
                    left={<CourseRegister courses={courses} href={links.courses} />}
                    right={<UpcomingSessions items={upcoming} href={links.calendar} />}
                />
                <Columns
                    left={<MarkingQueue rows={marking} markingNew={markingNew} />}
                    right={<ClassPerformance performance={performance} />}
                />
                <Note tone="sky">
                    Marks, feedback and released results are visible to students only after release. Every score change is kept as a revision in the record.
                </Note>
            </div>
            {current !== null && (
                <CourseActionDialog
                    title={current.title}
                    description={current.description}
                    actionLabel={current.label}
                    courses={courses}
                    hrefOf={current.href}
                    close={close}
                />
            )}
        </main>
    );
}
