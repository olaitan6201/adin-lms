import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type { DeskSubmission } from '@/types/assessments/assignments';
import { RecordName } from '../RecordDetails';
import { OriginalityBadge } from './OriginalityBadge';

/** A saved mark is final on this desk, so the queue filters and reads on the same standing. */
export function isMarked(submission: DeskSubmission): boolean {
    return submission.status === 'marked';
}

/**
 * One queue row's cells, in the order the queue's header names them.
 *
 * Kept out of the table so a marker's eye gets the whole row at once and the queue itself stays a filter,
 * a header and a pager.
 */
export function markingQueueRow(
    row: DeskSubmission,
    assignment: string | null,
    open: (row: DeskSubmission) => void,
): ReactNode[] {
    const marked = isMarked(row);

    return [
        <RecordName key="student" name={row.student} meta={row.matric} />,
        <span key="assignment" className="text-[13px] text-ink-600">
            {assignment ?? 'Not recorded'}
        </span>,
        <span key="submitted" className="text-[13px] text-ink-600">
            {row.submitted}
        </span>,
        row.late ? (
            <Badge key="timing" tone="amber">
                Late
            </Badge>
        ) : (
            <span key="timing" className="text-[12.5px] text-ink-400">
                On time
            </span>
        ),
        <Badge key="status" tone={marked ? 'emerald' : 'amber'}>
            {marked ? 'Marked' : 'Awaiting marking'}
        </Badge>,
        <OriginalityBadge key="originality" summary={row.originality} />,
        <span key="score" className="tnum text-[13px] font-medium">
            {row.score ?? '—'}
        </span>,
        <Action key="actions" size="sm" onClick={() => open(row)}>
            Open
        </Action>,
    ];
}
