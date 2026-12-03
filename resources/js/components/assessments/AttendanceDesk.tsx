import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { AttendanceBand, Learner, Session } from '@/types/assessments/attendance';
import { AttendanceDistribution } from './attendance/AttendanceDistribution';
import { AttendanceHistory } from './attendance/AttendanceHistory';

interface AttendanceDeskProps {
    session: Session;
    learners: Learner[];
    bands: readonly AttendanceBand[];
    sessionCount: number;
}

/** The class the register URL names, with the standing that sits beside it. */
export default function AttendanceDesk({ session, learners, bands, sessionCount }: AttendanceDeskProps) {
    return (
        <main className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Attendance"
                title={session.title}
                description={`${session.course} · ${session.date}`}
            />
            <AttendanceDistribution bands={bands} />
            <AttendanceHistory learners={learners} sessionCount={sessionCount} />
        </main>
    );
}
