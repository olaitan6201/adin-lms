import { Head } from '@inertiajs/react';
import { ClassInSession } from '@/components/lecturer/classroom/ClassInSession';
import { ClassRecordings } from '@/components/lecturer/classroom/ClassRecordings';
import { ScheduledClasses } from '@/components/lecturer/classroom/ScheduledClasses';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { LecturerClassroomData } from '@/types/lecturer/classroom';

/** The live card is rendered only while a class is inside its own start/end window. */
export default function Classroom({ classroom }: { classroom: LecturerClassroomData }) {
    const { description, semester, room, sessionsBadge, sessions, recordings, note } = classroom;

    return (
        <main>
            <Head title="Live classroom" />
            <PageHeader eyebrow="Classroom" title="Live classroom" description={description} />
            <div className="space-y-5">
                {room !== null && <ClassInSession room={room} />}
                <ScheduledClasses sessions={sessions} semester={semester} badge={sessionsBadge} />
                <ClassRecordings recordings={recordings} />
                <Note tone="sky" role="note">
                    {note}
                </Note>
            </div>
        </main>
    );
}
