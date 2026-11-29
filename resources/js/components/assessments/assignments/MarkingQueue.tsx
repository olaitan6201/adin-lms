import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { Submission } from '@/types/assessments/assignments';
import { RecordName } from '../RecordDetails';
import { exportSheet } from '@/lib/csv';

function isMarked(submission: Submission) {
    return submission.status === 'marked' || submission.status === 'feedback returned';
}

export function MarkingQueue({
    rows,
    awaiting,
    filterTitle,
    open,
}: {
    rows: Submission[];
    awaiting: number;
    filterTitle?: string;
    open: (row: Submission) => void;
}) {
    function downloadQueue() {
        exportSheet(
            'submission-queue',
            ['Student', 'Matric', 'Score'],
            rows.map((row) => [row.student, row.matric, row.score]),
        );
    }

    return (
        <Card
            title="Marking queue"
            subtitle={filterTitle || 'Submissions awaiting a score, written feedback and a returned script'}
            actions={
                <>
                    <Badge tone={filterTitle ? 'slate' : 'amber'}>
                        {filterTitle ? `${rows.length} submissions shown` : `${awaiting} awaiting`}
                    </Badge>
                    <Action
                        icon="sheet"
                        size="sm"
                        onClick={downloadQueue}
                    >
                        Export sheet
                    </Action>
                </>
            }
        >
            <Table
                columns={['Student', 'Submitted', 'Timing', 'Status', 'Score', '']}
                empty={filterTitle ? 'No submissions for this assignment.' : 'No submissions are awaiting marking.'}
                rowKeys={rows.map((script) => script.id)}
                rows={rows.map((r) => [
                    <RecordName key="student" name={r.student} meta={r.matric} />,
                    <span key="submitted" className="text-[13px] text-ink-600">
                        {r.submitted}
                    </span>,
                    r.late ? (
                        <Badge key="timing" tone="amber">
                            Late
                        </Badge>
                    ) : (
                        <span key="timing" className="text-[12.5px] text-ink-400">
                            On time
                        </span>
                    ),
                    <Badge key="status" tone={isMarked(r) ? 'emerald' : 'amber'}>
                        {isMarked(r) ? 'Marked' : 'Awaiting marking'}
                    </Badge>,
                    <span key="score" className="tnum text-[13px] font-medium">
                        {r.score ?? '—'}
                    </span>,
                    <Action key="actions" size="sm" onClick={() => open(r)}>
                        Open
                    </Action>,
                ])}
            />
        </Card>
    );
}
