import { router } from '@inertiajs/react';
import Classroom from '@/components/learning/Classroom';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { Archive, ClassSession, Room, SessionDraft } from '@/types/learning/study';

export default function AdminClassroom({ sessions, room, archive, store, offeringLookup }: {
    sessions: ClassSession[];
    room: Room | null;
    archive: Archive;
    store: string;
    offeringLookup: string;
}) {
    const { notify } = useWorkspaceOverlays();

    function persist(draft: SessionDraft) {
        const url = draft.sessionId ? `${store}/${draft.sessionId}` : store;

        router.post(
            url,
            {
                offering: draft.offering ?? '',
                title: draft.title,
                date: draft.date,
                start: draft.start,
                duration: draft.duration,
                meetingLink: draft.meetingLink,
            },
            {
                preserveScroll: true,
                onSuccess: () => notify(draft.sessionId ? 'Session updated.' : 'Session scheduled.'),
                onError: () => notify('Check the session details and try again.'),
            },
        );
    }

    return (
        <Classroom
            liveClasses={sessions}
            room={room}
            archive={archive}
            save={persist}
            offeringLookup={offeringLookup}
            persisted
        />
    );
}