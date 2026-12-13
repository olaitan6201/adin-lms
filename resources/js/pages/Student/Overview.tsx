import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { CohortNotices } from '@/components/student/CohortNotices';
import { ComingUp } from '@/components/student/ComingUp';
import { ContinueLearning } from '@/components/student/ContinueLearning';
import { CourseProgress } from '@/components/student/CourseProgress';
import { PendingAssignments } from '@/components/student/PendingAssignments';
import { ReleasedResults } from '@/components/student/ReleasedResults';
import { StudentTiles } from '@/components/student/StudentTiles';
import { Columns } from '@/components/overview/OverviewParts';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentOverviewData } from '@/types/student/overview';

/** A destination the server could not compute means the control is absent, never disabled. */
function headerActions(overview: StudentOverviewData): ReactNode[] | undefined {
    const actions: ReactNode[] = [];

    if (overview.downloadsHref !== null) {
        actions.push(
            <Action
                key="downloads"
                icon="download"
                href={overview.downloadsHref}
            >
                Download for offline
            </Action>,
        );
    }

    if (overview.resume !== null) {
        actions.push(
            <Action
                key="resume"
                icon="play"
                variant="primary"
                href={overview.resume.href}
            >
                {overview.resume.label}
            </Action>,
        );
    }

    if (actions.length === 0) {
        return undefined;
    }

    return actions;
}

export default function Overview({ overview }: { overview: StudentOverviewData }) {
    return (
        <main>
            <Head title="Dashboard" />
            <PageHeader
                eyebrow="Student"
                title={overview.greeting}
                description={overview.description}
                actions={headerActions(overview)}
            />
            <div className="space-y-5">
                <StudentTiles tiles={overview.tiles} />
                <Columns
                    left={<ContinueLearning study={overview.study} />}
                    right={
                        <ComingUp
                            items={overview.upcoming}
                            subtitle={overview.upcomingSubtitle}
                            horizon={overview.upcomingHorizon}
                        />
                    }
                />
                <Columns
                    seven
                    left={
                        <CourseProgress
                            courses={overview.courses}
                            subtitle={overview.coursesSubtitle}
                            href={overview.coursesHref}
                        />
                    }
                    right={
                        <PendingAssignments
                            rows={overview.pending}
                            pendingCount={overview.pendingCount}
                        />
                    }
                />
                <Columns
                    left={<ReleasedResults rows={overview.results} />}
                    right={<CohortNotices notices={overview.notices} />}
                />
                <Note tone="sky">
                    Only released results are visible to you. Scores under moderation or awaiting approval stay hidden until the examination officer publishes them.
                </Note>
            </div>
        </main>
    );
}
