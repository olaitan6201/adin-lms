import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { useDesk } from '@/components/registry/DeskPanel';
import { AssignmentsTab } from '@/components/lecturer/workspace/AssignmentsTab';
import { AttendanceTab } from '@/components/lecturer/workspace/AttendanceTab';
import { ContentTab } from '@/components/lecturer/workspace/ContentTab';
import { contentActions } from '@/components/lecturer/workspace/contentActions';
import { DiscussionsTab } from '@/components/lecturer/workspace/DiscussionsTab';
import { GradebookTab } from '@/components/lecturer/workspace/GradebookTab';
import { OverviewTab } from '@/components/lecturer/workspace/OverviewTab';
import { ResourcesTab } from '@/components/lecturer/workspace/ResourcesTab';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Tabs } from '@/components/ui/navigation/Tabs';
import type { LecturerWorkspaceData, WorkspaceTabId } from '@/types/lecturer/workspace';

export default function CourseWorkspace({
    workspace,
    tab,
}: {
    workspace: LecturerWorkspaceData;
    tab: WorkspaceTabId | null;
}) {
    const {
        header,
        links,
        defaults,
        counts,
        overview,
        content,
        resources,
        assignments,
        gradebook,
        attendance,
        discussion,
        note,
    } = workspace;
    const [active, setActive] = useState<string>(tab ?? 'overview');
    const [syncedTab, setSyncedTab] = useState<WorkspaceTabId | null>(tab);
    const desk = useDesk();
    const actions = contentActions(desk, links, defaults, content);

    if (tab !== syncedTab) {
        setSyncedTab(tab);
        setActive(tab ?? 'overview');
    }

    return (
        <main>
            <Head title={header.title} />
            <PageHeader
                eyebrow={header.eyebrow}
                title={header.title}
                description={header.meta.join(' · ')}
                actions={
                    <>
                        <Action icon="eye" href={links.preview}>
                            Preview as student
                        </Action>
                        <Action icon="plus" variant="primary" onClick={actions.add}>
                            Add content
                        </Action>
                    </>
                }
            />
            <div className="space-y-5">
                <Tabs
                    label="Course workspace"
                    active={active}
                    onChange={setActive}
                    items={[
                        {
                            id: 'overview',
                            label: 'Overview',
                            content: (
                                <OverviewTab
                                    overview={overview}
                                    onOpenTab={setActive}
                                    rosterHref={links.roster}
                                />
                            ),
                        },
                        {
                            id: 'content',
                            label: 'Content',
                            count: counts.content,
                            content: (
                                <ContentTab
                                    rows={content}
                                    onAdd={actions.add}
                                    onChapter={actions.chapter}
                                    onEdit={actions.edit}
                                />
                            ),
                        },
                        {
                            id: 'resources',
                            label: 'Resources',
                            count: counts.resources,
                            content: (
                                <ResourcesTab
                                    rows={resources}
                                    onUpload={actions.upload}
                                    onManage={actions.manage}
                                />
                            ),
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
            {desk.overlay}
        </main>
    );
}
