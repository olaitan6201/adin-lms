import { Head } from '@inertiajs/react';
import { AssignmentsTab } from '@/components/lecturer/workspace/AssignmentsTab';
import { AttendanceTab } from '@/components/lecturer/workspace/AttendanceTab';
import { ContentTab } from '@/components/lecturer/workspace/ContentTab';
import { DiscussionsTab } from '@/components/lecturer/workspace/DiscussionsTab';
import { GradebookTab } from '@/components/lecturer/workspace/GradebookTab';
import { OverviewTab } from '@/components/lecturer/workspace/OverviewTab';
import { ResourcesTab } from '@/components/lecturer/workspace/ResourcesTab';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Tabs } from '@/components/ui/navigation/Tabs';
import type { LecturerWorkspaceData } from '@/types/lecturer/workspace';

export default function CourseWorkspace({ workspace, tab }: { workspace: LecturerWorkspaceData; tab: string | null }) {
    const { header, counts, overview, content, resources, assignments, gradebook, attendance, discussion, note } =
        workspace;

    return (
        <main>
            <Head title={header.title} />
            <PageHeader
                eyebrow={header.eyebrow}
                title={header.title}
                description={header.meta.join(' · ')}
            />
            <div className="space-y-5">
                <Tabs
                    label="Course workspace"
                    defaultActive={tab ?? undefined}
                    items={[
                        { id: 'overview', label: 'Overview', content: <OverviewTab overview={overview} /> },
                        {
                            id: 'content',
                            label: 'Content',
                            count: counts.content,
                            content: <ContentTab rows={content} />,
                        },
                        {
                            id: 'resources',
                            label: 'Resources',
                            count: counts.resources,
                            content: <ResourcesTab rows={resources} />,
                        },
                        {
                            id: 'assignments',
                            label: 'Assignments',
                            count: counts.assignments,
                            content: <AssignmentsTab rows={assignments} />,
                        },
                        { id: 'gradebook', label: 'Gradebook', content: <GradebookTab gradebook={gradebook} /> },
                        { id: 'attendance', label: 'Attendance', content: <AttendanceTab attendance={attendance} /> },
                        { id: 'discussions', label: 'Discussions', content: <DiscussionsTab discussion={discussion} /> },
                    ]}
                />
                <Note tone="sky" role="note">
                    {note}
                </Note>
            </div>
        </main>
    );
}
