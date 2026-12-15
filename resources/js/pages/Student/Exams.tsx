import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { ExamsRowControls } from '@/components/student/ExamsRowControls';
import { LearnerTime } from '@/components/calendar/LearnerTime';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Toaster } from '@/components/ui/feedback/Toaster';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentExamRow, StudentExamsProps } from '@/types/student/exams';

const COLUMNS = ['Paper', 'Window', 'Attempts', 'Status', ''];
const TABLE_LABEL = 'Examinations across your courses';
const HEADER_DESCRIPTION = 'Every paper you are allowed to sit, with the window it opens and closes in.';
const EMPTY_TITLE = 'No examinations scheduled for you';
const EMPTY_BODY = 'When a lecturer schedules a paper for a course you are registered on, it appears here with its access window and what you can do next.';

/** The learner's own window on the reader's clock: no timezone name and no formatting done here. */
function windowCell(row: StudentExamRow): ReactNode {
    return (
        <span key="window" className="whitespace-nowrap text-[13px] text-ink-600">
            <LearnerTime instant={row.opens_at} />
            <span aria-hidden="true">{' – '}</span>
            <span className="sr-only">to</span>
            <LearnerTime instant={row.closes_at} />
        </span>
    );
}

/** The hall's attempt column, worded by the server: which attempt a sitting paper is on, otherwise what remains. */
function attemptsCell(row: StudentExamRow): ReactNode {
    return (
        <span key="attempts" className="text-[13px] tnum text-ink-600">
            {row.attempts}
        </span>
    );
}

/** The one control the start endpoint would honour: open a paper, resume a sitting one, read back a submitted one. */
function rowControl(row: StudentExamRow): ReactNode {
    if (row.start_url !== null) {
        return <ExamsRowControls row={row} />;
    }

    if (row.href === null || (row.state !== 'in_progress' && row.state !== 'submitted')) {
        return null;
    }

    const live = row.state === 'in_progress';
    const label = live ? 'Resume' : 'View paper';

    return (
        <Action
            href={row.href}
            size="sm"
            variant={live ? 'primary' : 'outline'}
            aria-label={`${label} — ${row.title}`}
        >
            {label}
        </Action>
    );
}

/** The five register columns, in the order the hall returns its rows. A row with no door keeps an empty cell. */
function registerCells(rows: readonly StudentExamRow[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="paper" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{row.title}</p>
            <p className="truncate text-[11px] text-ink-500">{row.course_code}</p>
        </div>,
        windowCell(row),
        attemptsCell(row),
        <Badge key="status" tone={row.tone}>{row.state_label}</Badge>,
        <div key="action" className="flex flex-col items-end gap-2">
            {rowControl(row)}
        </div>,
    ]);
}

/** An empty hall keeps the register card and states who fills it; the table never wraps a lone placeholder. */
function hallCard(exams: StudentExamsProps['exams']): ReactNode {
    if (exams.rows.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    icon="timer"
                    title={EMPTY_TITLE}
                    description={EMPTY_BODY}
                />
            </Card>
        );
    }

    return (
        <Card bodyClassName="p-0" subtitle={exams.description}>
            <Table
                caption={TABLE_LABEL}
                columns={COLUMNS}
                rows={registerCells(exams.rows)}
                rowKeys={exams.rows.map((row) => row.id)}
                scrollLabel={TABLE_LABEL}
            />
        </Card>
    );
}

/**
 * The learner's exam hall. Every figure, word, tone and destination is the read model's, so a row can only
 * offer what the start endpoint would still accept and nothing is pre-disabled on a client guess. A row states
 * the conditions its paper runs under, because a learner cannot accept rules they have not been shown. No
 * mark, question count, answer key, breach tally or release record exists in these props: a released grade is
 * the results page's to publish.
 */
export default function Exams({ exams }: StudentExamsProps) {
    return (
        <main>
            <Head title="My examinations" />
            <PageHeader
                eyebrow="Assessment"
                title="My examinations"
                description={HEADER_DESCRIPTION}
            />
            <div className="space-y-5">
                {hallCard(exams)}
            </div>
            <Toaster />
        </main>
    );
}
