import { useState } from 'react';
import Classroom from '@/components/learning/Classroom';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import { room, archive, liveClasses } from '@/data/learning/classroom';
import type { ClassSession, SessionDraft } from '@/types/learning/study';

export default function DemoAdminClassroom() {
    const [sessions, setSessions] = useState<ClassSession[]>(liveClasses);
    const { notify } = useWorkspaceOverlays();

    function save({ sessionId, title, course, duration, date, start, meetingLink, announcement }: SessionDraft) {
        const current = sessions.find((row) => row.id === sessionId);
        const details = { ...current?.details, date, start, meetingLink, announcement };
        const starts =
            current?.details?.date === date && current?.details?.start === start ? current.starts : `${date}, ${start}`;
        const fields = { title, course, duration, starts, details };

        if (current) {
            setSessions((rows) => rows.map((row) => (row.id === current.id ? { ...row, ...fields } : row)));
        } else {
            setSessions((rows) => [
                ...rows,
                {
                    ...fields,
                    id: crypto.randomUUID(),
                    attendees: 0,
                    capacity: 0,
                    mode: 'Conferencing link',
                    state: 'scheduled',
                },
            ]);
        }

        notify('Class saved locally. No announcement was sent.');
    }

    return (
        <Classroom
            liveClasses={sessions}
            room={room}
            archive={archive}
            save={save}
        />
    );
}