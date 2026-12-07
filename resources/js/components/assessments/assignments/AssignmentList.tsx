import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { Assignment } from '@/types/assessments/assignments';
import { RecordName, Status } from '../RecordDetails';

const PAGE_SIZE = 10;

function MarkedProgress({ marked, submitted }: { marked: number; submitted: number }) {
    const percent = submitted === 0 ? 0 : Math.min(100, Math.round((100 * marked) / submitted));

    return (
        <div className="flex w-32 items-center gap-2">
            <div className="prog-track">
                <div
                    className={`prog-fill ${percent === 100 ? 'bg-brand-500' : 'bg-amber-500'}`}
                    style={{ width: `${percent}%` }}
                />
            </div>
            <span className="tnum whitespace-nowrap text-[11px] font-medium text-ink-600">
                {`${marked}/${submitted} (${percent}%)`}
            </span>
        </div>
    );
}

export function AssignmentList({
    rows,
    create,
    edit,
    openMarking,
    sampleSubmissionCounts,
}: {
    rows: Assignment[];
    create: () => void;
    edit: (row: Assignment) => void;
    openMarking: (row: Assignment) => void;
    sampleSubmissionCounts?: Readonly<Record<string, number>>;
}) {
    const [page, setPage] = useState(1);
    const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
    const current = Math.min(page, pages);
    const start = (current - 1) * PAGE_SIZE;
    const shown = rows.slice(start, start + PAGE_SIZE);

    return (
        <Card
            className="assignment-list"
            title="Assignments"
            subtitle="Instructions, attachments, opening and closing dates, late rules and group work"
            actions={
                <>
                    <Badge>
                        {rows.length} {rows.length === 1 ? 'assignment' : 'assignments'}
                    </Badge>
                    <Action
                        size="sm"
                        variant="primary"
                        icon="plus"
                        onClick={create}
                    >
                        New assignment
                    </Action>
                </>
            }
        >
            <Table
                columns={['Assignment', 'State', 'Submitted', 'Late', 'Marked', '']}
                empty="No assignments configured yet."
                rowKeys={shown.map((row) => row.id)}
                rows={shown.map((r) => [
                    <RecordName key="assignment" name={r.title} meta={`${r.course} · due ${r.due}`} />,
                    <Status key="state" value={r.state} />,
                    <span key="submitted" className="tnum text-[13px]">
                        {sampleSubmissionCounts?.[r.id] ?? r.submissions} / {r.total}
                    </span>,
                    <span
                        key="late"
                        className={`tnum text-[13px] ${r.late ? 'text-amber-700' : 'text-ink-500'}`}
                    >
                        {r.late}
                    </span>,
                    <MarkedProgress
                        key="marked"
                        marked={r.marked}
                        submitted={sampleSubmissionCounts?.[r.id] ?? r.submissions}
                    />,
                    <div key="actions" className="flex justify-end gap-1.5">
                        <Action size="sm" onClick={() => edit(r)}>
                            Edit
                        </Action>
                        <Action size="sm" onClick={() => openMarking(r)}>
                            Mark
                        </Action>
                    </div>,
                ])}
            />
            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p role="status" className="text-[13px] text-ink-500">
                    {rows.length === 0
                        ? 'No assignments shown'
                        : `Showing ${start + 1}–${start + shown.length} of ${rows.length} · Page ${current} of ${pages}`}
                </p>
                {pages > 1 && (
                    <div className="flex gap-2">
                        <Action
                            size="sm"
                            disabled={current === 1}
                            onClick={() => setPage(current - 1)}
                        >
                            Previous
                        </Action>
                        <Action
                            size="sm"
                            disabled={current === pages}
                            onClick={() => setPage(current + 1)}
                        >
                            Next
                        </Action>
                    </div>
                )}
            </div>
        </Card>
    );
}
