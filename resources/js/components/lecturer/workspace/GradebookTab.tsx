import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceGradebook } from '@/types/lecturer/workspace';

function gradeTone(grade: string | null): string {
    if (grade === null) {
        return 'slate';
    }

    return grade === 'A' ? 'emerald' : grade === 'F' ? 'rose' : 'slate';
}

function gradeCells(gradebook: WorkspaceGradebook): ReactNode[][] {
    return gradebook.rows.map((row) => [
        <span key="student" className="font-medium text-ink-800">
            {row.student}
        </span>,
        <span key="matric" className="font-mono text-[11.5px] text-ink-500">
            {row.matric}
        </span>,
        ...row.marks.map((mark, index) => (
            <span key={`mark-${index}`} className="tnum text-[13px]">
                {mark}
            </span>
        )),
        <span key="total" className="tnum text-[13px] font-semibold">
            {row.total ?? '—'}
        </span>,
        <Badge key="grade" tone={gradeTone(row.grade)}>
            {row.grade ?? '—'}
        </Badge>,
        <span key="state" className="text-[12.5px] text-ink-500">
            {row.stateLabel ?? '—'}
        </span>,
    ]);
}

export function GradebookTab({ gradebook }: { gradebook: WorkspaceGradebook | null }) {
    if (gradebook === null) {
        return (
            <Card title="Scores" subtitle="Current sheet for this course">
                <EmptyState
                    icon="sheet"
                    title="No gradebook has been set up for this course"
                    description="The score sheet appears once the gradebook and its assessment items are recorded."
                />
            </Card>
        );
    }

    const columns = [
        'Student',
        'Matric',
        ...gradebook.columns.map((column) => column.short),
        'Total',
        'Grade',
        'Result',
    ];

    return (
        <Card title="Scores" subtitle="Current sheet for this course">
            <Table
                columns={columns}
                rows={gradeCells(gradebook)}
                rowKeys={gradebook.rows.map((row) => row.id)}
                caption="Course score sheet"
                scrollLabel="Course score sheet"
                empty="No students are registered against this gradebook yet."
            />
        </Card>
    );
}
