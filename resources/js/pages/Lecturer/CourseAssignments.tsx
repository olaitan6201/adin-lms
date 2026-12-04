import { AssignmentDesk } from '@/components/assessments/assignments/AssignmentDesk';
import type { AssignmentDeskData } from '@/types/assessments/assignments';

export default function CourseAssignments(props: AssignmentDeskData) {
    return (
        <main className="assessment-view space-y-5">
            <AssignmentDesk
                {...props}
                title="Assignments and marking"
                description="Set instructions and rules, track what has arrived, and return marked work with written feedback."
                sections={['Assignments', 'Marking queue', 'Rules and feedback']}
            />
        </main>
    );
}
