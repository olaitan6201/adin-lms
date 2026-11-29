import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { RecordName } from '@/components/assessments/RecordDetails';
import { gradebookStageLabels } from '@/types/assessments/gradebookDesk';
import type { GradebookColumn, GradebookRow, GradebookStage } from '@/types/assessments/gradebookDesk';

const stageTones: Partial<Record<GradebookStage, 'emerald' | 'sky' | 'rose'>> = {
    published: 'emerald',
    approved: 'sky',
    correction_requested: 'rose',
};

function stageTone(stage: GradebookRow['state']) {
    return stageTones[stage ?? 'uncomputed'] ?? 'slate';
}

type Props = {
    subtitle: string;
    columns: GradebookColumn[];
    rows: GradebookRow[];
    stage: GradebookStage | '';
    changeStage: (stage: GradebookStage | '') => void;
    term: string;
    changeTerm: (term: string) => void;
    download: () => void;
};

export function GradebookSheet({
    subtitle,
    columns,
    rows,
    stage,
    changeStage,
    term,
    changeTerm,
    download,
}: Props) {
    const headings = [
        'Learner',
        ...columns.map((column) => `${column.short} /${column.maximum}`),
        'Total',
        'Grade',
        'Standing',
        '',
    ];

    return (
        <Card
            title="Score sheet"
            subtitle={subtitle}
            actions={
                <Action
                    size="sm"
                    icon="sheet"
                    onClick={download}
                >
                    Result sheet
                </Action>
            }
            bodyClassName="p-0"
        >
            <div className="flex flex-wrap items-end gap-3 border-b border-ink-100 px-5 py-4">
                <Label className="grid gap-1.5" htmlFor="gradebook-stage">
                    Standing
                    <NativeSelect
                        id="gradebook-stage"
                        size="sm"
                        value={stage}
                        className="min-w-44"
                        onChange={(event) => changeStage(event.target.value as GradebookStage | '')}
                    >
                        <NativeSelectOption value="">All standings</NativeSelectOption>
                        {Object.entries(gradebookStageLabels).map(([value, label]) => (
                            <NativeSelectOption key={value} value={value}>
                                {label}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
                <Label className="grid gap-1.5" htmlFor="gradebook-learner">
                    Find learner
                    <Input
                        id="gradebook-learner"
                        className="h-8 w-full max-w-56"
                        placeholder="Name or matric number"
                        value={term}
                        onChange={(event) => changeTerm(event.target.value)}
                    />
                </Label>
                <small className="ml-auto text-xs text-ink-400">
                    Marks are recorded against each assessment item and released only after approval.
                </small>
            </div>
            <Table
                columns={headings}
                rowKeys={rows.map((row) => row.id)}
                scrollLabel="Gradebook score sheet"
                empty="No learner matches this filter."
                rows={rows.map((row) => [
                    <RecordName
                        key="learner"
                        name={row.student}
                        meta={row.matric}
                    />,
                    ...row.marks.map((mark, index) => (
                        <span key={`mark-${index}`} className="tnum text-[13px]">
                            {mark}
                        </span>
                    )),
                    <span key="total" className="tnum text-[13px] font-semibold text-ink-900">
                        {row.total ?? '—'}
                    </span>,
                    <span key="grade" className="text-[13px] font-medium">
                        {row.grade ?? '—'}
                    </span>,
                    <Badge key="stage" tone={stageTone(row.state)}>
                        {gradebookStageLabels[row.state ?? 'uncomputed']}
                    </Badge>,
                    <div key="actions" className="flex justify-end gap-2">
                        {row.evidence !== null && (
                            <Action
                                size="sm"
                                href={row.evidence}
                            >
                                Moderation
                            </Action>
                        )}
                        {row.sheet !== null && (
                            <Action
                                size="sm"
                                variant="ghost"
                                href={row.sheet}
                            >
                                Sheet
                            </Action>
                        )}
                    </div>,
                ])}
            />
        </Card>
    );
}
