import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentResultRow } from '@/types/student/overview';

const COLUMNS = ['Code', 'Course', 'CA', 'Mid', 'Total', 'Grade'];
const TABLE_LABEL = 'Results released to you';

/** Null means the published revision had no input of the kinds feeding this column. */
function contributionCell(value: string | null): ReactNode {
    if (value === null) {
        return <span className="text-[13px] text-ink-500">Not available</span>;
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

/** Only published revisions reach this table, so the grade badge is always emerald. */
function resultCells(rows: readonly StudentResultRow[]): ReactNode[][] {
    return rows.map((row) => [
        <span
            key="code"
            className="font-mono text-[12px] font-medium text-ink-700"
        >
            {row.code}
        </span>,
        <span
            key="course"
            className="font-medium text-ink-800"
        >
            {row.title}
        </span>,
        contributionCell(row.ca),
        contributionCell(row.mid),
        <span
            key="total"
            className="font-semibold text-[13px] tnum"
        >
            {row.total}
        </span>,
        <Badge
            key="grade"
            tone="emerald"
        >
            {row.grade}
        </Badge>,
    ]);
}

function resultsBody(rows: readonly StudentResultRow[]) {
    if (rows.length === 0) {
        return (
            <EmptyState
                icon="award"
                title="No results have been released to you yet"
                description="Marks stay hidden until the examination officer publishes them. Released results appear here with the CA and mid-term contribution for each course."
            />
        );
    }

    return (
        <Table
            columns={COLUMNS}
            rows={resultCells(rows)}
            rowKeys={rows.map((row) => row.id)}
            caption={TABLE_LABEL}
            scrollLabel={TABLE_LABEL}
        />
    );
}

export function ReleasedResults({ rows }: { rows: readonly StudentResultRow[] }) {
    return (
        <Section
            title="Released results"
            subtitle="Scores released to you by the examination officer"
        >
            {resultsBody(rows)}
        </Section>
    );
}
