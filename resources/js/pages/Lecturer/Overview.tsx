import { Head } from '@inertiajs/react';
import { ClassPerformance } from '@/components/lecturer/ClassPerformance';
import { CourseRegister } from '@/components/lecturer/CourseRegister';
import { LecturerTiles } from '@/components/lecturer/LecturerTiles';
import { MarkingQueue } from '@/components/lecturer/MarkingQueue';
import { UpcomingSessions } from '@/components/lecturer/UpcomingSessions';
import { Columns } from '@/components/overview/OverviewParts';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { LecturerOverviewData, LecturerOverviewLinks } from '@/types/lecturer/overview';

/** The header offers an action only when the server can name a real destination. */
function headerActions(links: LecturerOverviewLinks) {
    if (!links.materials && !links.assignment) {
        return undefined;
    }

    return (
        <>
            {links.materials && (
                <Action icon="upload" href={links.materials}>
                    Upload material
                </Action>
            )}
            {links.assignment && (
                <Action icon="plus" variant="primary" href={links.assignment}>
                    Create assignment
                </Action>
            )}
        </>
    );
}

export default function Overview({ overview }: { overview: LecturerOverviewData }) {
    const { greeting, description, links, tiles, courses, upcoming, marking, markingNew, performance } = overview;

    return (
        <main>
            <Head title="Dashboard" />
            <PageHeader
                eyebrow="Teaching"
                title={greeting}
                description={description}
                actions={headerActions(links)}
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
        </main>
    );
}
