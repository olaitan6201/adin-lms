import { Head } from '@inertiajs/react';
import { CommunicationMessages } from '@/components/student/CommunicationMessages';
import { CommunicationSpaces } from '@/components/student/CommunicationSpaces';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Tabs } from '@/components/ui/navigation/Tabs';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentCommunicationData } from '@/types/student/communication';
import type { ReactNode } from 'react';

/** A destination the server could not compute means the control is absent, never disabled. */
function headerActions(settingsHref: string | null): ReactNode[] | undefined {
    if (settingsHref === null) {
        return undefined;
    }

    return [
        <Action
            key="settings"
            icon="bell"
            href={settingsHref}
        >
            Notification settings
        </Action>,
    ];
}

/**
 * The prototype's student tabs (`shared-communication.js:26`): Course forums, My groups, Messages. Each pane
 * is fed by the learner's own scope, so a row appears only with the registration or membership behind it.
 */
export default function Communication({ communication }: { communication: StudentCommunicationData }) {
    const { conversations, forums, groups } = communication;

    return (
        <main>
            <Head title="Communication" />
            <PageHeader
                eyebrow="Engagement"
                title="Communication"
                description={communication.description}
                actions={headerActions(communication.settingsHref)}
            />
            <div className="space-y-5">
                <Tabs
                    label="Communication"
                    items={[
                        {
                            id: 'forums',
                            label: 'Course forums',
                            count: forums.length,
                            content: (
                                <CommunicationSpaces
                                    rows={forums}
                                    heading="Course forums"
                                    subtitle="Moderated discussion on the courses you are registered for"
                                    nameColumn="Forum"
                                    countColumn="Threads"
                                    emptyTitle="You have no course forums yet"
                                    emptyBody="A forum appears here the moment a lecturer opens one on a course you are registered for."
                                    emptyIcon="message"
                                />
                            ),
                        },
                        {
                            id: 'groups',
                            label: 'My groups',
                            count: groups.length,
                            content: (
                                <CommunicationSpaces
                                    rows={groups}
                                    heading="Your study groups"
                                    subtitle="The groups you are entered on and the space each one works in"
                                    nameColumn="Group"
                                    countColumn="Members"
                                    emptyTitle="You are not in a study group yet"
                                    emptyBody="Your lecturer enters learners into study groups. A group you belong to appears here with its own space."
                                    emptyIcon="users"
                                />
                            ),
                        },
                        {
                            id: 'messages',
                            label: 'Messages',
                            count: conversations.length,
                            content: <CommunicationMessages threads={conversations} />,
                        },
                    ]}
                />
                <Note tone="sky">{communication.note}</Note>
            </div>
        </main>
    );
}
