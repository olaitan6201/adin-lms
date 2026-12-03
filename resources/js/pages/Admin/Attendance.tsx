import AttendanceDesk from '@/components/assessments/AttendanceDesk';
import type { AttendanceBand, Learner, Session } from '@/types/assessments/attendance';

export default function AdminAttendance({ session, learners, bands, sessionCount }: {
    session: Session;
    learners: Learner[];
    bands: AttendanceBand[];
    sessionCount: number;
}) {
    return (
        <AttendanceDesk
            session={session}
            learners={learners}
            bands={bands}
            sessionCount={sessionCount}
        />
    );
}
