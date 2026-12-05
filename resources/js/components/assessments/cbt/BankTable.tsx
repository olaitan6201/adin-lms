import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { RecordName } from '@/components/assessments/RecordDetails';
import type { CbtBank } from '@/types/assessments/cbtDesk';
import { questionKindLabels } from '@/types/assessments/cbtDesk';

type Props = {
    rows: CbtBank[];
    author: boolean;
    open: (bank: CbtBank) => void;
    create: () => void;
};

function typeLabels(types: string) {
    return types
        .split(', ')
        .map((kind) => questionKindLabels[kind] ?? kind)
        .join(', ');
}

export function BankTable({ rows, author, open, create }: Props) {
    const questions = rows.reduce((sum, row) => sum + row.questions, 0);

    return (
        <Card
            title="Question banks"
            subtitle="Objective, short answer, essay, programming and practical items kept per course and topic"
            actions={
                <>
                    <Badge tone="emerald">{questions} questions</Badge>
                    {author && (
                        <Action
                            size="sm"
                            icon="plus"
                            variant="primary"
                            onClick={create}
                        >
                            New question
                        </Action>
                    )}
                </>
            }
            bodyClassName="p-0"
        >
            <Table
                columns={['Bank', 'Items', 'Types', 'Access', '']}
                rowKeys={rows.map((row) => row.id)}
                rows={rows.map((row) => [
                    <RecordName
                        key="bank"
                        name={row.topic}
                        meta={`${row.courseTitle} · ${row.course}`}
                    />,
                    <span key="items" className="tnum text-[13px]">
                        {row.questions}
                    </span>,
                    <span key="types" className="text-[13px] text-ink-500">
                        {typeLabels(row.types) || 'No questions yet'}
                    </span>,
                    <Badge key="access" tone={row.access === 'restricted' ? 'amber' : 'slate'}>
                        {row.access === 'restricted' ? 'Restricted to officers' : 'Open to lecturer'}
                    </Badge>,
                    <div key="actions" className="flex justify-end">
                        <Action size="sm" onClick={() => open(row)}>
                            Open bank
                        </Action>
                    </div>,
                ])}
            />
        </Card>
    );
}
