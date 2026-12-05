import { CbtDesk } from '@/components/assessments/cbt/CbtDesk';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';

export default function AdminCbt(props: CbtDeskData) {
    return (
        <main className="assessment-view space-y-5">
            <CbtDesk
                {...props}
                title="CBT examinations"
                description="Build banks, schedule sittings, run them under controlled access, and hold each score until the marker releases it."
                sections={['Question banks', 'Examinations', 'Security and invigilation']}
            />
        </main>
    );
}
