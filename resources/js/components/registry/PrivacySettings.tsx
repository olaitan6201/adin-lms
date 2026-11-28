import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { Records } from './Records';
import { Switches, type SwitchList } from './RegistrySwitches';

export function Privacy({
    privacy,
    retentionRules,
}: {
    privacy: SwitchList;
    retentionRules: {
        data: string;
        period: string;
        basis: string;
    }[];
}) {
    return (
        <>
            <Card
                title="Data protection and retention"
                subtitle="Personal data is restricted, stored securely, and deleted or archived on schedule"
            >
                <Switches items={privacy} />
                <Note>
                    Education is treated as a designated major-importance sector for data protection purposes. The data
                    protection officer reports to the institutional register.
                </Note>
            </Card>
            <Records
                title="Retention schedule"
                columns={['Data set', 'Retention', 'Basis']}
                rows={retentionRules.map((rule) => [
                    <span key="data" className="font-medium text-ink-800">
                        {rule.data}
                    </span>,
                    <span key="period" className="text-[13px] text-ink-600">
                        {rule.period}
                    </span>,
                    <span key="basis" className="text-[13px] text-ink-500">
                        {rule.basis}
                    </span>,
                ])}
            />
        </>
    );
}