import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { RecordName } from '@/components/assessments/RecordDetails';
import type { GradebookHistoryEntry } from '@/types/assessments/gradebookDesk';

export function GradebookHistory({
    entries,
    subtitle = 'The latest score revisions, each with the value it replaced, its reason and its author',
}: {
    entries: GradebookHistoryEntry[];
    subtitle?: string;
}) {
    return (
        <Card
            title="Score and result history"
            subtitle={subtitle}
            bodyClassName="p-0"
        >
            <Table
                columns={['When', 'Who', 'Change', 'Reason']}
                rowKeys={entries.map((entry, index) => `${entry.when}-${index}`)}
                scrollLabel="Score and result history"
                empty="No score has been recorded or changed on this gradebook yet."
                rows={entries.map((entry) => [
                    <span key="when" className="whitespace-nowrap text-[13px] text-ink-500">
                        {entry.when}
                    </span>,
                    <RecordName
                        key="who"
                        name={entry.who}
                        meta={entry.change.split(' · ')[0]}
                    />,
                    <span key="change" className="text-[13px] text-ink-800">
                        {entry.change}
                    </span>,
                    <span key="reason" className="text-[13px] text-ink-500">
                        {entry.reason}
                    </span>,
                ])}
            />
        </Card>
    );
}
