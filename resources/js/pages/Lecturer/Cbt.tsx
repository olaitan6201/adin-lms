import { CbtDesk } from '@/components/assessments/cbt/CbtDesk';
import { BackLink } from '@/components/ui/navigation/BackLink';
import type { LecturerCbtData } from '@/types/assessments/cbtDesk';

export default function LecturerCbt({ workspace, ...props }: LecturerCbtData) {
    return (
        <main className="assessment-view space-y-5">
            {workspace && <BackLink href={workspace}>Workspace</BackLink>}
            <CbtDesk
                {...props}
                title="CBT examinations"
                description="Build banks, schedule sittings, run them under controlled access, and hold results until an officer releases them."
                sections={['Question banks', 'Examinations', 'Security and invigilation']}
            />
        </main>
    );
}
