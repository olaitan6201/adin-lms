import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentResultsRow } from '@/types/student/results';

const SCORES_TITLE = 'Released scores';
/** Names the three component columns without claiming they add up to the printed total. */
const SCORES_SUBTITLE = 'Continuous assessment, mid-term and final components';
/** One accessible name for the dashboard preview and this full sheet. */
const TABLE_LABEL = 'Results released to you';
const COLUMNS = ['Code', 'Course', 'CA', 'Mid', 'Final', 'Total', 'Grade'];

const EMPTY_TITLE = 'No result has been released to you yet';
/** The closing note already carries the moderation rule, so this says when rows appear and what one holds. */
const EMPTY_BODY = 'Results appear here as the examination officer publishes them. Each one shows its continuous assessment, mid-term and final components beside the published total.';

/**
 * A component the published revision carries no frozen input for. Never a bare figure: a printed cipher in
 * this column reads as a mark the learner failed. The app's missing-value word stays the spoken name.
 */
function absentCell(): ReactNode {
    return (
        <span className="text-[13px] text-ink-500">
            <span aria-hidden="true">—</span>
            <span className="sr-only">Not available</span>
        </span>
    );
}

function componentCell(value: string | null): ReactNode {
    if (value === null || value === '') {
        return absentCell();
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

/** The total is the figure of record, so it keeps the prototype's own semibold emphasis. */
function totalCell(value: string | null): ReactNode {
    if (value === null || value === '') {
        return absentCell();
    }

    return <span className="font-semibold text-[13px] tnum">{value}</span>;
}

/** One tone for every grade word: the scale is free text, so a colour could only claim a rank it does not have. */
function resultCells(rows: readonly StudentResultsRow[]): ReactNode[][] {
    return rows.map((row) => [
        <span
            key="code"
            className="font-mono text-[12px] font-medium text-ink-700"
        >
            {row.code}
        </span>,
        <span
            key="course"
            className="wrap-anywhere font-medium text-ink-800"
        >
            {row.title}
        </span>,
        componentCell(row.ca),
        componentCell(row.mid),
        componentCell(row.final),
        totalCell(row.total),
        <Badge key="grade" tone="emerald">
            {row.grade}
        </Badge>,
    ]);
}

/**
 * The two counts the sheet is measured by. Both are the server's tallies of the learner's own results, so
 * the card still names a pending revision when no row has been released to the table yet.
 */
function countBadges(released: number, pending: number): ReactNode {
    return (
        <>
            <Badge tone="emerald">
                {`${released} released`}
            </Badge>
            <Badge tone="amber">
                {`${pending} pending`}
            </Badge>
        </>
    );
}

function scoresBody(rows: readonly StudentResultsRow[]): ReactNode {
    if (rows.length === 0) {
        return (
            <EmptyState
                description={EMPTY_BODY}
                icon="award"
                title={EMPTY_TITLE}
            />
        );
    }

    return (
        <Table
            caption={TABLE_LABEL}
            columns={COLUMNS}
            rowKeys={rows.map((row) => row.id)}
            rows={resultCells(rows)}
            scrollLabel={TABLE_LABEL}
        />
    );
}

/**
 * The learner's score sheet: every released course, newest published revision first, in the order the
 * shared read returns them. Nothing is counted, averaged or reconciled here — every figure is a string
 * the gradebook published.
 */
export function ResultsTable({ pending, released, rows }: {
    pending: number;
    released: number;
    rows: readonly StudentResultsRow[];
}) {
    return (
        <Section
            actions={countBadges(released, pending)}
            subtitle={SCORES_SUBTITLE}
            title={SCORES_TITLE}
        >
            {scoresBody(rows)}
        </Section>
    );
}
