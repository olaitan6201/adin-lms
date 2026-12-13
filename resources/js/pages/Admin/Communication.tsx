import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/ui/navigation/Sections';
import { AnnouncementsPanel } from '@/components/community/CommunicationAnnouncements';
import { ForumsPanel, ThreadsPanel } from '@/components/community/CommunicationPanels';
import { GroupsPanel } from '@/components/community/CommunicationGroups';
import { MessagesPanel } from '@/components/community/CommunicationMessages';
import type {
    AnnouncementRow,
    CommunicationColumns,
    CommunicationLinks,
    ConversationRow,
    ForumRow,
    GroupRow,
    ThreadRead,
} from '@/components/community/CommunicationTypes';

/** The prototype tab set for this desk, in order: shared-communication.js. */
const sections = ['forums', 'groups', 'messages', 'notices'] as const;

type Section = (typeof sections)[number];

export default function AdminCommunication({ announcements, forums, groups, messages, threads, columns, links, store }: {
    announcements: AnnouncementRow[];
    forums: ForumRow[];
    groups: GroupRow[];
    messages: ConversationRow[];
    threads: ThreadRead;
    columns: CommunicationColumns;
    links: CommunicationLinks;
    store: string;
}) {
    const page = usePage();
    const [section, setSection] = useState<Section>(() => requestedSection(page.url));
    const form = useForm({ title: '', body: '' });

    function publish(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function composeNotice() {
        setSection('notices');
    }

    const items = [
        {
            id: 'forums' as const,
            label: 'Forums and threads',
            panel: (
                <div className="space-y-4">
                    <ForumsPanel forums={forums} columns={columns.forums} />
                    <ThreadsPanel threads={threads} columns={columns.threads} />
                </div>
            ),
        },
        {
            id: 'groups' as const,
            label: 'Group discussions',
            panel: <GroupsPanel groups={groups} columns={columns.groups} />,
        },
        {
            id: 'messages' as const,
            label: 'Messages',
            count: messages.length,
            panel: <MessagesPanel conversations={messages} inboxUrl={links.inbox} />,
        },
        {
            id: 'notices' as const,
            label: 'Announcements',
            panel: (
                <AnnouncementsPanel
                    announcements={announcements}
                    columns={columns.announcements}
                    recoveryUrl={links.deliveryFailures}
                    title={form.data.title}
                    titleError={form.errors.title}
                    body={form.data.body}
                    error={form.errors.body}
                    processing={form.processing}
                    change={(value) => form.setData('body', value)}
                    changeTitle={(value) => form.setData('title', value)}
                    publish={publish}
                />
            ),
        },
    ];

    return (
        <main className="min-w-0 space-y-5">
            <Head title="Communication" />
            <PageHeader
                eyebrow="Communication"
                title="Communication"
                description="Moderated course forums, private messages, and announcements to cohorts and to the whole institution."
                actions={(
                    <>
                        <Action size="sm" icon="bell" href={links.notificationSettings}>
                            Notification settings
                        </Action>
                        <Action
                            size="sm"
                            icon="send"
                            variant="primary"
                            onClick={composeNotice}
                        >
                            New announcement
                        </Action>
                    </>
                )}
            />
            <Sections items={items} active={section} change={setSection} />
            <Note tone="sky">
                Messages and forum posts are scoped to the writer and the intended audience. Guardians see only
                progress that has been explicitly approved for them.
            </Note>
        </main>
    );
}

/** The prototype remembers one open tab per desk; the URL makes it shareable. */
function requestedSection(url: string): Section {
    const query = url.slice(url.indexOf('?') + 1);
    const requested = new URLSearchParams(query).get('section');

    return sections.find((id) => id === requested) ?? 'forums';
}
