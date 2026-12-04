import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { useDesk } from '@/components/registry/DeskPanel';
import { Icon } from '@/components/icons/Icon';
import { ContentTab } from '@/components/lecturer/workspace/ContentTab';
import { contentActions } from '@/components/lecturer/workspace/contentActions';
import { DiscussionsTab } from '@/components/lecturer/workspace/DiscussionsTab';
import { OverviewTab } from '@/components/lecturer/workspace/OverviewTab';
import { ResourcesTab } from '@/components/lecturer/workspace/ResourcesTab';
import { Action } from '@/components/ui/controls/Action';
import { ActionMenu, type ActionItem } from '@/components/ui/controls/ActionMenu';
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
        discussion,
        note,
    } = workspace;
    const [active, setActive] = useState<string>(tab ?? 'overview');
    const [syncedTab, setSyncedTab] = useState<WorkspaceTabId | null>(tab);
    const desk = useDesk();
    const actions = contentActions(desk, links, defaults, content);
    const destinations: ActionItem[] = [
        { label: 'Preview as student', icon: 'eye', href: links.preview },
        { label: 'Assignments', icon: 'clipboard', href: links.assignments },
        { label: 'Gradebook', icon: 'chart', href: links.gradebook },
        { label: 'Attendance', icon: 'calendarCheck', href: links.attendance },
    ];

    if (tab !== syncedTab) {
        setSyncedTab(tab);
        setActive(tab ?? 'overview');
    }

    return (
        <main>
            <Head title={header.title} />
            <Link
                href={links.courses}
                className="mb-2 inline-flex items-center gap-1 text-[13px] font-medium text-ink-500 transition-colors hover:text-ink-800"
            >
                <Icon name="chevronLeft" className="size-4" />
                My courses
            </Link>
            <PageHeader
                eyebrow={header.eyebrow}
                title={header.title}
                description={header.meta.join(' · ')}
                actions={
                    <>
                        <ActionMenu items={destinations} />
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
                            id: 'discussions',
                            label: 'Discussions',
                            content: <DiscussionsTab discussion={discussion} />,
                        },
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
