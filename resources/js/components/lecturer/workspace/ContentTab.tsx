import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Progress } from '@/components/registry/RecordMeasures';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceModuleRow } from '@/types/lecturer/workspace';

const STATE_TONES: Record<string, string> = {
    published: 'emerald',
    scheduled: 'sky',
    restricted: 'amber',
    draft: 'amber',
};

const CHAPTER_PARTS = [
    'Objectives',
    'Explanation',
    'Illustrations',
    'Worked examples',
    'Practical examples',
    'Exercises',
    'Revision questions',
    'Activities and quizzes',
    'Summary',
    'References and reading list',
];

function moduleCells(
    rows: readonly WorkspaceModuleRow[],
    onEdit: (row: WorkspaceModuleRow) => void,
): ReactNode[][] {
    return rows.map((row) => [
        <span key="week" className="font-mono text-[11.5px] font-medium text-ink-500">
            {row.order}
        </span>,
        <span key="title" className="font-medium text-ink-800">
            {row.title}
        </span>,
        <span key="items" className="tnum text-[13px]">
            {row.items}
        </span>,
        <Progress key="progress" n={row.completion} label={`${row.title} learner progress`} />,
        <Badge key="state" tone={STATE_TONES[row.state] ?? 'slate'}>
            {row.stateLabel}
        </Badge>,
        <div key="actions" className="flex justify-end">
            <Action size="sm" onClick={() => onEdit(row)}>
                Edit
            </Action>
        </div>,
    ]);
}

export function ContentTab({
    rows,
    onAdd,
    onChapter,
    onEdit,
}: {
    rows: WorkspaceModuleRow[];
    onAdd: () => void;
    onChapter: () => void;
    onEdit: (row: WorkspaceModuleRow) => void;
}) {
    return (
        <div className="space-y-5">
            <Card
                title="Weekly modules"
                subtitle="Content structure and learner progress per module"
                actions={
                    <>
                        <Action size="sm" icon="plus" onClick={onAdd}>
                            Add module
                        </Action>
                        <Action size="sm" icon="edit" onClick={onChapter}>
                            Write chapter
                        </Action>
                    </>
                }
            >
                <Table
                    columns={['Week', 'Module', 'Items', 'Progress', 'State', '']}
                    rows={moduleCells(rows, onEdit)}
                    rowKeys={rows.map((row) => row.id)}
                    caption="Weekly modules"
                    scrollLabel="Weekly modules"
                    empty="No modules have been created for this course yet."
                />
            </Card>
            <Card title="Chapter manuscript structure" subtitle="What a complete chapter carries">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {CHAPTER_PARTS.map((part) => (
                        <div key={part} className="flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2.5">
                            <span className="text-brand-600">
                                <Icon name="check" className="size-3.5" />
                            </span>
                            <span className="text-[13px] text-ink-700">{part}</span>
                        </div>
                    ))}
                </div>
            </Card>
        </div>
    );
}
