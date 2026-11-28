import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Sections } from '@/components/ui/navigation/Sections';
import {
    AnnouncementsPanel,
    DeliveryPanel,
    ForumsPanel,
    GroupsPanel,
    type AnnouncementRow,
    type DeliverySummary,
    type ForumRow,
    type GroupRow,
} from '@/components/community/CommunicationPanels';

export default function AdminCommunication({ announcements, forums, groups, deliveries, store }: {
    announcements: AnnouncementRow[];
    forums: ForumRow[];
    groups: GroupRow[];
    deliveries: DeliverySummary;
    store: string;
}) {
    const [section, setSection] = useState('announcements');
    const form = useForm({ body: '' });

    function publish(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    }

    const items = [
        {
            id: 'announcements',
            label: 'Announcements',
            count: announcements.length,
            panel: (
                <AnnouncementsPanel
                    announcements={announcements}
                    body={form.data.body}
                    error={form.errors.body}
                    processing={form.processing}
                    change={(body) => form.setData('body', body)}
                    publish={publish}
                />
            ),
        },
        {
            id: 'forums',
            label: 'Forums and threads',
            count: forums.length,
            panel: <ForumsPanel forums={forums} />,
        },
        {
            id: 'groups',
            label: 'Group discussions',
            count: groups.length,
            panel: <GroupsPanel groups={groups} />,
        },
        {
            id: 'delivery',
            label: 'Delivery health',
            count: deliveries.pending + deliveries.failed,
            panel: <DeliveryPanel deliveries={deliveries} />,
        },
    ];

    return (
        <main className="min-w-0 space-y-5">
            <Head title="Communication" />
            <PageHeader
                eyebrow="Communication"
                title="Communication"
                description="Institution announcements, course forums, study groups and the delivery state of outbound notices."
            />
            <Sections items={items} active={section} change={setSection} />
        </main>
    );
}