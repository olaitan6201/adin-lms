import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { AttendanceLearner } from '@/types/lecturer/attendance';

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
    learners: readonly AttendanceLearner[];
    sessionCount: number;
}

export function StudentHistory({ learners, sessionCount }: HistoryProps) {
    const rows = learners.map(({ name, matric, percent, counted, total }) => {
        const percentTone = percent < 50
            ? 'tnum text-[13px] font-semibold text-rose-700'
            : 'tnum text-[13px] text-ink-600';

        return [
            <div key="student" className="min-w-0">
                <p className="truncate font-medium text-ink-800">{name}</p>
                <p className="truncate font-mono text-[11px] text-ink-400">{matric}</p>
            </div>,
            <span key="percent" className={percentTone}>
                {percent}%
            </span>,
            <span key="sessions" className="tnum text-[13px]">
                {counted} / {total}
            </span>,
            <span key="standing">{standing(percent)}</span>,
        ];
    });

    return (
        <Card
            title="Per-student history"
            subtitle={`Attendance across the ${sessionCount} recorded ${sessionCount === 1 ? 'session' : 'sessions'} this semester`}
        >
            <Table
                columns={['Student', 'Percentage', 'Sessions', 'Standing']}
                rows={rows}
                rowKeys={learners.map((learner) => learner.value)}
                caption="Per-student attendance history"
                scrollLabel="Per-student attendance history"
                empty="No attendance has been saved for this offering yet."
            />
        </Card>
    );
}
