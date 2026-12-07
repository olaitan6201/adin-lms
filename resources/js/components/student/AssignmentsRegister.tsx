import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Section } from '@/components/overview/AdminOverviewSection';
import type { StudentAssignmentRow } from '@/types/student/assignments';

const COLUMNS = ['Assignment', 'Due', 'Status', 'Score', ''];
const TABLE_LABEL = 'Assignments across your courses';
const EMPTY_TITLE = 'You have no assignments yet';
const EMPTY_BODY = 'Assignments appear here once your lecturer sets one for a course you are registered in. Each one states its due time, what you handed in and any feedback returned to you.';

/** The row's door is the server's own word for this learner's state: no word, or no href, is no control. */
function rowAction(row: StudentAssignmentRow): ReactNode {
    const { actionLabel, href, title } = row;

    if (href === null || actionLabel === null) {
        return null;
    }

    return (
        <Action
            size="sm"
            href={href}
            aria-label={`${actionLabel} ${title}`}
        >
            {actionLabel}
        </Action>
    );
}

/** A released mark, or the app's own absence word. Never a hyphen, never a zero. */
function scoreCell(score: string | null): ReactNode {
    if (score === null) {
        return <span className="text-[13px] text-ink-500">Not available</span>;
    }

    return <span className="text-[13px] font-semibold tnum">{score}</span>;
}

/** The five prototype columns. A scheduled row keeps its empty action cell: there is no door yet. */
function registerCells(rows: readonly StudentAssignmentRow[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="assignment" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{row.title}</p>
            <p className="truncate text-[11px] text-ink-500">{row.code}</p>
        </div>,
        <span key="due" className="text-[13px] text-ink-600">{row.due}</span>,
        <Badge key="status" tone={row.tone}>{row.state}</Badge>,
        scoreCell(row.score),
        <div key="action" className="flex justify-end">
            {rowAction(row)}
        </div>,
    ]);
}

/** Below `sm` the row is a card, so no learner scrolls sideways to find the due one. */
function RegisterCard({ row }: { row: StudentAssignmentRow }) {
    const action = rowAction(row);

    return (
        <li className="rounded-md border border-ink-100 p-4">
            <h3 className="font-semibold text-ink-800">{row.title}</h3>
            <p className="mt-0.5 text-[11px] text-ink-500">{row.code}</p>
            <dl className="mt-3 space-y-2 text-sm">
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Due</dt>
                    <dd className="tnum">{row.due}</dd>
                </div>
                <div className="flex items-start justify-between gap-3">
                    <dt className="text-ink-500">Status</dt>
                    <dd>
                        <Badge tone={row.tone}>{row.state}</Badge>
                    </dd>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Score</dt>
                    <dd>{scoreCell(row.score)}</dd>
                </div>
            </dl>
            {action !== null && (
                <div className="mt-3">
                    {action}
                </div>
            )}
        </li>
    );
}

/** The table and its card twin: the table hides below `sm`, the cards hide above it. */
function registerLists(rows: readonly StudentAssignmentRow[]): ReactNode {
    return (
        <>
            <div className="hidden sm:block">
                <Table
                    columns={COLUMNS}
                    rows={registerCells(rows)}
                    rowKeys={rows.map((row) => row.id)}
                    caption={TABLE_LABEL}
                    scrollLabel={TABLE_LABEL}
                />
            </div>
            <ul className="space-y-3 sm:hidden">
                {rows.map((row) => (
                    <RegisterCard
                        key={row.id}
                        row={row}
                    />
                ))}
            </ul>
        </>
    );
}

/** A cleared desk keeps no badge. The words are the server's, never rebuilt from the count here. */
function outstandingBadge(outstanding: number, label: string): ReactNode {
    if (outstanding === 0) {
        return undefined;
    }

    return <Badge tone="amber">{label}</Badge>;
}

/** An empty register swaps both lists for the honest card; the count covers every row, not a slice. */
export function AssignmentsRegister({ rows, outstanding, outstandingLabel }: {
    rows: readonly StudentAssignmentRow[];
    outstanding: number;
    outstandingLabel: string;
}) {
    if (rows.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    icon="clipboard"
                    title={EMPTY_TITLE}
                    description={EMPTY_BODY}
                />
            </Card>
        );
    }

    return (
        <Section
            title="Your assignments"
            subtitle="Across all registered courses"
            actions={outstandingBadge(outstanding, outstandingLabel)}
        >
            {registerLists(rows)}
        </Section>
    );
}
