import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { RecordName } from '../RecordDetails';
import type { PendingAssignmentItem } from '@/types/assessments/assignments';

type Props = {
    rows: PendingAssignmentItem[];
    configure: (row: PendingAssignmentItem) => void;
};

/**
 * The items the desk's creation door made and nobody has configured yet. Each row says what the person
 * set on the door — the title, the maximum and the share the course gives it — and opens the settings
 * form for that item, where the window, rules and rubric are recorded.
 */
export function PendingAssignments({ rows, configure }: Props) {
    return (
        <Card
            className="pending-assignments"
            title="Awaiting settings"
            subtitle="Created from the door and not yet given a submission window, rules or rubric"
            actions={<Badge tone="amber">{`${rows.length} ${rows.length === 1 ? 'item' : 'items'}`}</Badge>}
        >
            <Table
                columns={['Assignment', 'Maximum', 'Share of grade', '']}
                empty="Every assignment on this desk has its settings."
                rowKeys={rows.map((row) => row.id)}
                rows={rows.map((row) => [
                    <RecordName
                        key="assignment"
                        name={row.title}
                        meta={row.course ? row.course : 'This course'}
                    />,
                    <span key="maximum" className="tnum text-[13px]">
                        {row.maximum}
                    </span>,
                    <span key="weight" className="tnum text-[13px]">
                        {`${row.weight}%`}
                    </span>,
                    <div key="actions" className="flex justify-end">
                        <Action size="sm" onClick={() => configure(row)}>
                            Record settings
                        </Action>
                    </div>,
                ])}
            />
        </Card>
    );
}
