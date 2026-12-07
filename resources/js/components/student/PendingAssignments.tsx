import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentPendingRow } from '@/types/student/overview';

const COLUMNS = ['Assignment', 'Due', 'Status', ''];
const TABLE_LABEL = 'Assignments you have not submitted';

/** The head carries a count, not a button. A clear desk still keeps its title. */
function outstandingBadge(pendingCount: number) {
    if (pendingCount === 0) {
        return undefined;
    }

    return <Badge tone="amber">{pendingCount} outstanding</Badge>;
}

/** `tone` and `state` are the server's rule; the course line here is not mono. */
function pendingCells(rows: readonly StudentPendingRow[]): ReactNode[][] {
    return rows.map((row) => [
        <div
            key="assignment"
            className="min-w-0"
        >
            <p className="truncate font-medium text-ink-800">{row.title}</p>
            <p className="truncate text-[11px] text-ink-500">{row.code}</p>
        </div>,
        <span
            key="due"
            className="text-[13px] text-ink-600"
        >
            {row.due}
        </span>,
        <Badge
            key="status"
            tone={row.tone}
        >
            {row.state}
        </Badge>,
        <div
            key="action"
            className="flex justify-end"
        >
            <Action
                size="sm"
                href={row.href}
                aria-label={`Open ${row.title}`}
            >
                Open
            </Action>
        </div>,
    ]);
}

function pendingBody(rows: readonly StudentPendingRow[]) {
    if (rows.length === 0) {
        return (
            <EmptyState
                icon="check"
                title="Nothing is outstanding"
                description="Assignments you have not submitted, and group work that is still open, appear here with their due dates."
            />
        );
    }

    return (
        <Table
            columns={COLUMNS}
            rows={pendingCells(rows)}
            rowKeys={rows.map((row) => row.id)}
            caption={TABLE_LABEL}
            scrollLabel={TABLE_LABEL}
        />
    );
}

export function PendingAssignments({ rows, pendingCount }: {
    rows: readonly StudentPendingRow[];
    pendingCount: number;
}) {
    return (
        <Section
            title="Pending assignments"
            subtitle="Work that is outstanding across your courses"
            actions={outstandingBadge(pendingCount)}
        >
            {pendingBody(rows)}
        </Section>
    );
}
