import { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { AllocatedCourses } from '@/components/lecturer/AllocatedCourses';
import { CoursePreparation } from '@/components/lecturer/CoursePreparation';
import { RequestAllocationDialog } from '@/components/lecturer/RequestAllocationDialog';
import { StudentBands } from '@/components/lecturer/StudentBands';
import { TeachingWorkload } from '@/components/lecturer/TeachingWorkload';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { LecturerCoursesData, LecturerCoursesLinks } from '@/types/lecturer/courses';

const NOTE_COPY = 'These courses are scoped to allocations made to you by your institution. Marks, feedback and released results are visible to students only after release.';

/** The header offers an action only when the server names a real destination. */
function headerActions(links: LecturerCoursesLinks, request: () => void) {
    return (
        <>
            {links.workload && (
                <Action icon="chart" href={links.workload}>
                    Teaching workload
                </Action>
            )}
            <Action icon="plus" variant="primary" onClick={request}>
                Request allocation
            </Action>
        </>
    );
}

export default function Courses({ courses, flash }: { courses: LecturerCoursesData; flash: string | null }) {
    const { description, semester, links, routes, counts, courseBadge, studentBadge, progressBasis } = courses;
    const { courses: allocated, workload, preparation, preparationOverflow, students } = courses;
    const [requesting, setRequesting] = useState(false);

    useEffect(() => {
        if (!flash) {
            return;
        }

        toast(flash);
        router.replaceProp('flash', null);
    }, [flash]);

    function openRequest() {
        setRequesting(true);
    }

    function closeRequest() {
        setRequesting(false);
    }

    return (
        <main>
            <Head title="My courses" />
            <PageHeader
                eyebrow="Teaching"
                title="My courses"
                description={description}
                actions={headerActions(links, openRequest)}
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
            <Toaster />
            {requesting && (
                <RequestAllocationDialog
                    requestUrl={routes.request}
                    offeringsUrl={routes.offerings}
                    close={closeRequest}
                    sent={closeRequest}
                />
            )}
        </main>
    );
}
