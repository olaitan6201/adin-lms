import { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { AnswerRequests } from './availability/AnswerRequests';
import { OfferedTimes } from './availability/OfferedTimes';
import { PublishTimes } from './availability/PublishTimes';
import { YourMeetings } from './availability/YourMeetings';
import { Note } from '@/components/ui/feedback/Note';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Tabs } from '@/components/ui/navigation/Tabs';
import type { LecturerAvailabilityProps } from '@/types/lecturer/availability';

const HEADER = 'Put times on the board for your learners, answer the asks sitting on them and keep the meetings you accepted.';
const WITHDRAW_NOTE = 'Taking a time down releases every seat on it and tells each learner holding one. An ask you cannot keep is declined here; a learner gives their own seat back.';

/**
 * The lecturer's own register of availability. Each tab is one read of `AvailabilityDesk`, and every count,
 * word, tone and destination comes from it: a card offers only the write its own endpoint would still accept,
 * each write is a form post the server revalidates under the slot's row lock, and the desk flashes back the
 * outcome the controller worded. A cancel control is absent because `DecideBookingRequest` refuses one.
 */
export default function Availability({ desk, flash }: LecturerAvailabilityProps) {
    const [tab, setTab] = useState('times');

    useEffect(() => {
        if (!flash) {
            return;
        }

        toast(flash);
        router.replaceProp('flash', null);
    }, [flash]);

    return (
        <main className="assessment-view space-y-5">
            <Head title="My availability" />
            <PageHeader
                description={HEADER}
                eyebrow="Availability"
                title="My availability"
            />
            <Tabs
                active={tab}
                items={[
                    {
                        id: 'times',
                        label: 'Offered times',
                        count: desk.slots.length,
                        content: (
                            <div className="space-y-5">
                                <PublishTimes
                                    coursesHref={desk.lookups.courses}
                                    publishUrl={desk.hrefs.publish}
                                />
                                <Note tone="amber">{WITHDRAW_NOTE}</Note>
                                <OfferedTimes slots={desk.slots} />
                            </div>
                        ),
                    },
                    {
                        id: 'requests',
                        label: 'Requests waiting',
                        count: desk.waiting,
                        content: <AnswerRequests requests={desk.requests} />,
                    },
                    {
                        id: 'meetings',
                        label: 'Your meetings',
                        count: desk.kept,
                        content: <YourMeetings agenda={desk.agenda} />,
                    },
                ]}
                label="Availability views"
                onChange={setTab}
            />
            <Toaster />
        </main>
    );
}
