import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { Learner } from '@/types/assessments/attendance';
import { RecordName } from '../RecordDetails';

function standing(percent: number) {
    if (percent < 50) {
        return <Badge tone="rose">Below threshold</Badge>;
    }

    if (percent < 75) {
        return <Badge tone="amber">Watch</Badge>;
    }

    return <Badge tone="emerald">Good</Badge>;
}

interface HistoryProps {
    learners: Learner[];
    sessionCount: number;
}

export function AttendanceHistory({ learners, sessionCount }: HistoryProps) {
    const rows = learners.map(({ name, matric, percent, counted, total }) => {
        const percentTone = percent < 50
            ? 'tnum text-[13px] font-semibold text-rose-700'
            : 'tnum text-[13px] text-ink-600';

        return [
            <RecordName key="student" name={name} meta={matric} />,
            <span key="percent" className={percentTone}>
                {percent}%
            </span>,
            <span key="sessions" className="tnum text-[13px]">
                {counted} / {total}
            </span>,
            standing(percent),
        ];
    });

    return (
        <Card
            title="Per-student history"
            subtitle={`Present of counted attendance across ${sessionCount} sessions in the last 30 days`}
        >
            <Table
                columns={['Student', 'Percentage', 'Sessions', 'Standing']}
                rows={rows}
                rowKeys={learners.map((learner) => learner.value)}
            />
        </Card>
    );
}
