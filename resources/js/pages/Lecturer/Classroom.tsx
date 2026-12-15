import Classroom from '@/components/learning/Classroom';
import { postClassroom } from '@/components/learning/classroomRequests';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { OfferingScope } from '@/types/learning/classroom';
import type { Archive, ClassSession, Room, SessionDraft } from '@/types/learning/study';

export default function LecturerClassroom({ sessions, room, archive, store, offeringLookup, scope, attendanceSessionId }: {
    sessions: ClassSession[];
    room: Room | null;
    archive: Archive;
    store: string;
    offeringLookup: string;
    scope: OfferingScope | null;
    attendanceSessionId: string | null;
}) {
    const { notify } = useWorkspaceOverlays();
    const attendanceTarget = sessions.find((session) => session.id === attendanceSessionId);

    async function persist(draft: SessionDraft) {
        const url = draft.sessionId ? `${store}/${draft.sessionId}` : store;
        await postClassroom(url, {
            offering: draft.offering ?? '',
            title: draft.title,
            date: draft.date,
            start: draft.start,
            duration: draft.duration,
            meetingProvider: draft.meetingProvider === '' ? null : draft.meetingProvider,
            meetingLink: draft.meetingLink,
            clearMeetingLink: draft.clearMeetingLink ?? false,
            announcement: draft.announcement,
            status: draft.status ?? 'scheduled',
            recordingMaterialId: draft.recordingMaterialId ?? null,
            expected_revision: draft.expectedRevision === undefined ? null : String(draft.expectedRevision),
        });
        notify(draft.sessionId ? 'Session updated.' : 'Session scheduled.');
    }

    return (
        <Classroom
            liveClasses={sessions}
            room={room}
            archive={archive}
            save={persist}
            offeringLookup={offeringLookup}
            offeringScope={scope}
            attendanceTarget={attendanceTarget}
            persisted
        />
    );
}
