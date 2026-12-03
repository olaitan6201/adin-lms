import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceAssignmentRow } from '@/types/lecturer/workspace';

const STATE_TONES = { open: 'emerald', scheduled: 'sky', closed: 'slate' } as const;

function assignmentCells(rows: readonly WorkspaceAssignmentRow[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="assignment" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{row.title}</p>
            <p className="truncate text-[11px] text-ink-400">
                {row.due === null ? 'No due date' : `Due ${row.due}`}
            </p>
        </div>,
        <span key="submitted" className="tnum text-[13px]">
            {row.submitted} / {row.total}
        </span>,
        <Badge key="state" tone={STATE_TONES[row.state]}>
            {row.stateLabel}
        </Badge>,
        <div key="open" className="flex justify-end">
            <Action size="sm" href={row.href}>
                Open
            </Action>
        </div>,
    ]);
}

export function AssignmentsTab({ rows }: { rows: WorkspaceAssignmentRow[] }) {
    return (
        <Card title="Assignments in this course" subtitle="Instructions, rules and marking progress">
            <Table
                columns={['Assignment', 'Submitted', 'State', '']}
                rows={assignmentCells(rows)}
                rowKeys={rows.map((row) => row.id)}
                caption="Assignments in this course"
                scrollLabel="Assignments in this course"
                empty="No assignments have been added to this course yet."
            />
        </Card>
    );
}
