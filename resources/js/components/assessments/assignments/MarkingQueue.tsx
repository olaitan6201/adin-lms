import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { DeskSubmission } from '@/types/assessments/assignments';
import { RecordName } from '../RecordDetails';
import { exportSheet } from '@/lib/csv';

function isMarked(submission: DeskSubmission) {
    return submission.status === 'marked' || submission.status === 'feedback returned';
}

export function MarkingQueue({
    rows,
    awaiting,
    filter = null,
    open,
}: {
    rows: DeskSubmission[];
    awaiting: number;
    filter?: { id: string; title: string } | null;
    open: (row: DeskSubmission) => void;
}) {
    const shown = filter === null ? rows : rows.filter((row) => row.assignmentId === filter.id);

    function downloadQueue() {
        exportSheet(
            'submission-queue',
            ['Student', 'Matric', 'Score'],
            shown.map((row) => [row.student, row.matric, row.score]),
        );
    }

    return (
        <Card
            title="Marking queue"
            subtitle={
                filter === null
                    ? 'Submissions awaiting a score, written feedback and a returned script'
                    : `Submissions for ${filter.title}`
            }
            actions={
                <>
                    <Badge tone={filter === null ? 'amber' : 'slate'}>
                        {filter === null ? `${awaiting} awaiting` : `${shown.length} submissions shown`}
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
                empty={
                    filter === null
                        ? 'No submissions are awaiting marking.'
                        : 'No submissions await marking for this assignment.'
                }
                rowKeys={shown.map((script) => script.id)}
                rows={shown.map((r) => [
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
