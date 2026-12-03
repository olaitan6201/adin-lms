import { Head } from '@inertiajs/react';
import { AllocatedCourses } from '@/components/lecturer/AllocatedCourses';
import { CoursePreparation } from '@/components/lecturer/CoursePreparation';
import { StudentBands } from '@/components/lecturer/StudentBands';
import { TeachingWorkload } from '@/components/lecturer/TeachingWorkload';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { LecturerCoursesData, LecturerCoursesLinks } from '@/types/lecturer/courses';

const NOTE_COPY = 'These courses are scoped to allocations made to you by your institution. Marks, feedback and released results are visible to students only after release.';

/** The header offers an action only when the server names a real destination. */
function headerActions(links: LecturerCoursesLinks) {
    if (!links.workload && !links.request) {
        return undefined;
    }

    return (
        <>
            {links.workload && (
                <Action icon="chart" href={links.workload}>
                    Teaching workload
                </Action>
            )}
            {links.request && (
                <Action icon="plus" variant="primary" href={links.request}>
                    Request allocation
                </Action>
            )}
        </>
    );
}

export default function Courses({ courses }: { courses: LecturerCoursesData }) {
    const { description, semester, links, counts, courseBadge, studentBadge, progressBasis } = courses;
    const { courses: allocated, workload, preparation, preparationOverflow, students } = courses;

    return (
        <main>
            <Head title="My courses" />
            <PageHeader
                eyebrow="Teaching"
                title="My courses"
                description={description}
                actions={headerActions(links)}
            />
            <div className="space-y-5">
                <AllocatedCourses
                    courses={allocated}
                    semester={semester}
                    counts={counts}
                    courseBadge={courseBadge}
                    studentBadge={studentBadge}
                    progressBasis={progressBasis}
                />
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    <TeachingWorkload rows={workload} />
                    <CoursePreparation rows={preparation} overflow={preparationOverflow} />
                    <StudentBands students={students} />
                </div>
                <Note tone="sky" role="note">
                    {NOTE_COPY}
                </Note>
            </div>
        </main>
    );
}
