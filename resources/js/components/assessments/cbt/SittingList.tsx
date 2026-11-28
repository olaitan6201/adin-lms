import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { Exam } from '@/types/assessments/cbt';
import { RecordName } from '../RecordDetails';

function stateTone(state: string) {
    return state === 'completed' ? 'emerald' : 'sky';
}

function releaseTone(release: string) {
    return release === 'Released' ? 'emerald' : 'amber';
}

function sentenceCase(value: string) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

export function SittingList({
    sittings,
    open,
    onSchedule,
}: {
    sittings: Exam[];
    open: (exam: Exam) => void;
    onSchedule: () => void;
}) {
    return (
        <Card
            title="Examinations"
            subtitle="Access window, attempt limit, accommodations and result release control"
            actions={
                <>
                    <Badge tone="sky">
                        {sittings.filter((sitting) => sitting.state === 'scheduled').length} scheduled
                    </Badge>
                    <Action
                        size="sm"
                        icon="plus"
                        variant="primary"
                        onClick={onSchedule}
                    >
                        Schedule examination
                    </Action>
                </>
            }
        >
            <Table
                columns={['Examination', 'Date', 'Duration', 'Attempts', 'State', 'Result release', '']}
                rowKeys={sittings.map((sitting) => sitting.id)}
                rows={sittings.map((exam) => [
                    <RecordName key="exam" name={exam.title} meta={exam.course} />,
                    <span key="date" className="text-[13px] text-ink-600">
                        {exam.date}
                    </span>,
                    <span key="duration" className="tnum text-[13px]">
                        {exam.duration}
                    </span>,
                    <span key="attempts" className="tnum text-[13px]">
                        {exam.attempts} / {exam.candidates}
                    </span>,
                    <Badge key="state" tone={stateTone(exam.state)}>
                        {sentenceCase(exam.state)}
                    </Badge>,
                    <Badge key="release" tone={releaseTone(exam.release)}>
                        {exam.release}
                    </Badge>,
                    <div key="actions" className="flex justify-end">
                        <Action size="sm" onClick={() => open(exam)}>
                            Blueprint
                        </Action>
                    </div>,
                ])}
            />
        </Card>
    );
}