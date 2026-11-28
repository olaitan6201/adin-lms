import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { ScoreChange } from '@/types/assessments/gradebook';

export function HistoryPanel({ entries }: { entries: ScoreChange[] }) {
    return (
        <Card
            title="Score and result history"
            subtitle="Every change keeps the previous value, the reason and the author"
        >
            <Table
                columns={['When', 'Who', 'Change', 'Reason']}
                rows={entries.map((entry) => [
                    <span key="when" className="text-[13px] text-ink-600">{entry.when}</span>,
                    <span key="who" className="font-medium text-ink-800">{entry.who}</span>,
                    <span key="change" className="text-[13px] text-ink-700">{entry.change}</span>,
                    <span key="reason" className="text-[13px] text-ink-500">{entry.reason}</span>,
                ])}
            />
        </Card>
    );
}