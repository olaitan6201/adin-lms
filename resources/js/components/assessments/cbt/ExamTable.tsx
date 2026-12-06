import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { RecordName } from '@/components/assessments/RecordDetails';
import type { CbtExam } from '@/types/assessments/cbtDesk';

type Props = {
    rows: CbtExam[];
    open: (exam: CbtExam) => void;
};

function stateTone(state: string) {
    return state === 'closed' ? 'emerald' : state === 'open' ? 'amber' : 'sky';
}

function releaseTone(release: string) {
    return release === 'Released' ? 'emerald' : 'amber';
}

function sentenceCase(value: string) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

export function ExamTable({ rows, open }: Props) {
    const scheduled = rows.filter((row) => row.state === 'scheduled').length;

    return (
        <Card
            title="Examinations"
            subtitle="Access window, duration, attempts recorded, accommodations and release status"
            actions={<Badge tone="sky">{scheduled} scheduled</Badge>}
            bodyClassName="p-0"
        >
            <Table
                columns={['Examination', 'Date', 'Duration', 'Attempts', 'State', 'Result release', '']}
                empty="No sitting is scheduled here yet. Use Schedule examination to build a paper from a question bank."
                rowKeys={rows.map((row) => row.id)}
                rows={rows.map((row) => [
                    <RecordName key="exam" name={row.title} meta={row.course} />,
                    <span key="date" className="text-[13px] text-ink-600">
                        {row.date}
                    </span>,
                    <span key="duration" className="tnum text-[13px]">
                        {row.duration}
                    </span>,
                    <span key="attempts" className="tnum text-[13px]">
                        {row.attempts} / {row.candidates}
                    </span>,
                    <Badge key="state" tone={stateTone(row.state)}>
                        {sentenceCase(row.state)}
                    </Badge>,
                    <Badge key="release" tone={releaseTone(row.release)}>
                        {row.release}
                    </Badge>,
                    <div key="actions" className="flex justify-end">
                        <Action size="sm" onClick={() => open(row)}>
                            Blueprint
                        </Action>
                    </div>,
                ])}
            />
        </Card>
    );
}
