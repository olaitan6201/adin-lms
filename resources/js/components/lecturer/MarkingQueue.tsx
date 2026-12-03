import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerMarkingRow } from '@/types/lecturer/overview';

/** Punctuality is only asserted when a due date exists on the record. */
function timingBadge(late: boolean | null) {
    if (late === null) {
        return null;
    }

    if (late) {
        return <Badge tone="amber">Late</Badge>;
    }

    return <Badge tone="emerald">On time</Badge>;
}

function markableRows(rows: readonly LecturerMarkingRow[]): boolean {
    return rows.some((row) => row.markHref !== null);
}

function queueCells(rows: readonly LecturerMarkingRow[], markable: boolean): ReactNode[][] {
    return rows.map((row) => {
        const cells: ReactNode[] = [
            <div key="student" className="min-w-0">
                <p className="font-medium text-ink-800">{row.student}</p>
                {row.matric && <p className="font-mono text-[11px] text-ink-400">{row.matric}</p>}
            </div>,
            <span key="assignment" className="text-[13px] text-ink-600">
                {row.assignment}
            </span>,
            <span key="submitted" className="text-[12.5px] text-ink-500">
                {row.submitted}
            </span>,
            <span key="timing">{timingBadge(row.late)}</span>,
        ];

        if (markable) {
            cells.push(
                row.markHref ? (
                    <Action
                        key="mark"
                        href={row.markHref}
                        size="sm"
                        aria-label={`Mark ${row.student} for ${row.assignment}`}
                    >
                        Mark
                    </Action>
                ) : (
                    <span key="mark" />
                ),
            );
        }

        return cells;
    });
}

export function MarkingQueue({ rows, markingNew }: { rows: readonly LecturerMarkingRow[]; markingNew: number }) {
    const markable = markableRows(rows);
    const columns = markable
        ? ['Student', 'Assignment', 'Submitted', 'Timing', 'Action']
        : ['Student', 'Assignment', 'Submitted', 'Timing'];

    return (
        <Section
            title="Waiting for you"
            subtitle="Submitted work with no mark recorded yet"
            actions={markingNew > 0 ? <Badge tone="amber">{markingNew} new</Badge> : undefined}
        >
            {rows.length === 0 ? (
                <EmptyState
                    icon="check"
                    title="Nothing is waiting to be marked"
                    description="Submitted work appears here until a mark is recorded for it."
                />
            ) : (
                <Table
                    columns={columns}
                    rows={queueCells(rows, markable)}
                    rowKeys={rows.map((row) => row.id)}
                    caption="Work submitted without a mark"
                    scrollLabel="Work submitted without a mark"
                />
            )}
        </Section>
    );
}
