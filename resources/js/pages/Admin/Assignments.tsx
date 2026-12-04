import { AssignmentDesk } from '@/components/assessments/assignments/AssignmentDesk';
import type { AssignmentDeskData } from '@/types/assessments/assignments';

export default function AdminAssignments(props: AssignmentDeskData) {
    return (
        <main className="assessment-view space-y-5">
            <AssignmentDesk
                {...props}
                title="Assignments"
                description="Institution-wide view of assignment design, submission volume and marking throughput."
                sections={['Assignments', 'Submission queue', 'Rules and feedback']}
            />
        </main>
    );
}
