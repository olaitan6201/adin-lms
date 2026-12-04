import { useState, type ChangeEvent } from 'react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { DeskSubmission } from '@/types/assessments/assignments';
import { RecordName } from '../RecordDetails';
import { exportSheet } from '@/lib/csv';

const PAGE_SIZE = 10;

type StatusFilter = 'all' | 'awaiting' | 'marked';

function isMarked(submission: DeskSubmission) {
    return submission.status === 'marked';
}

function matchesStatus(submission: DeskSubmission, status: StatusFilter) {
    if (status === 'all') {
        return true;
    }

    return status === 'marked' ? isMarked(submission) : !isMarked(submission);
}

export function MarkingQueue({
    rows,
    awaiting,
    assignments,
    filterLookup,
    filter = null,
    changeFilter,
    open,
}: {
    rows: DeskSubmission[];
    awaiting: number;
    assignments: readonly { id: string; title: string }[];
    filterLookup: string;
    filter?: { id: string; title: string } | null;
    changeFilter: (next: { id: string; title: string } | null) => void;
    open: (row: DeskSubmission) => void;
}) {
    const [status, setStatus] = useState<StatusFilter>('all');
    const [page, setPage] = useState(1);
    const titles = new Map(assignments.map((assignment) => [assignment.id, assignment.title]));
    const filtered = rows.filter((row) => {
        const scoped = filter === null || row.assignmentId === filter.id;

        return scoped && matchesStatus(row, status);
    });
    const pages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const current = Math.min(page, pages);
    const start = (current - 1) * PAGE_SIZE;
    const shown = filtered.slice(start, start + PAGE_SIZE);

    function chooseAssignment(option: ReferenceOption | null) {
        setPage(1);
        changeFilter(option === null ? null : { id: option.value, title: option.label });
    }

    function chooseStatus(event: ChangeEvent<HTMLSelectElement>) {
        setPage(1);
        setStatus(event.target.value as StatusFilter);
    }

    function downloadQueue() {
        exportSheet(
            'submission-queue',
            ['Student', 'Matric', 'Score'],
            filtered.map((row) => [row.student, row.matric, row.score]),
        );
    }

    return (
        <Card
            title="Marking queue"
            subtitle={
                filter === null
                    ? 'Every submission with its marking status; saved marks stay on the desk'
                    : `Submissions for ${filter.title}`
            }
            actions={
                <>
                    <Badge tone={awaiting > 0 ? 'amber' : 'slate'}>{`${awaiting} awaiting`}</Badge>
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
            <div className="mb-4 flex flex-wrap items-end gap-3">
                <SearchableSelect
                    compact
                    href={filterLookup}
                    name="assignment"
                    label="Filter by assignment"
                    initialValue={filter?.id}
                    initialLabel={filter?.title}
                    onSelect={chooseAssignment}
                />
                <label className="grid gap-1.5 text-sm font-medium">
                    Status
                    <NativeSelect value={status} onChange={chooseStatus}>
                        <NativeSelectOption value="all">Any status</NativeSelectOption>
                        <NativeSelectOption value="awaiting">Awaiting marking</NativeSelectOption>
                        <NativeSelectOption value="marked">Marked</NativeSelectOption>
                    </NativeSelect>
                </label>
            </div>
            <Table
                columns={['Student', 'Assignment', 'Submitted', 'Timing', 'Status', 'Score', '']}
                empty="No submissions match the current filters."
                rowKeys={shown.map((script) => script.id)}
                rows={shown.map((r) => [
                    <RecordName key="student" name={r.student} meta={r.matric} />,
                    <span key="assignment" className="text-[13px] text-ink-600">
                        {titles.get(r.assignmentId) ?? 'Not recorded'}
                    </span>,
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
            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p role="status" className="text-[13px] text-ink-500">
                    {filtered.length === 0
                        ? 'No submissions shown'
                        : `Showing ${start + 1}–${start + shown.length} of ${filtered.length} · Page ${current} of ${pages}`}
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
