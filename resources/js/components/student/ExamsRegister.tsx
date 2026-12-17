import type { ReactNode } from 'react';
import { ExamsRowControls } from './ExamsRowControls';
import { LearnerTime } from '@/components/calendar/LearnerTime';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentExamRow, StudentExamsProps } from '@/types/student/exams';

const COLUMNS = ['Paper', 'Window', 'Attempts', 'Status', ''];
const TABLE_LABEL = 'Examinations across your courses';
const EMPTY_TITLE = 'No examinations scheduled for you';
const EMPTY_BODY = 'When a lecturer schedules a paper for a course you are registered on, it appears here with its access window and what you can do next.';

/** The learner's own window on the reader's clock: no timezone name and no formatting done here. */
function windowNodes(row: StudentExamRow): ReactNode {
    return (
        <>
            <LearnerTime instant={row.opens_at} />
            <span aria-hidden="true">{' – '}</span>
            <span className="sr-only">to</span>
            <LearnerTime instant={row.closes_at} />
        </>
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
        <span key="window" className="whitespace-nowrap text-[13px] text-ink-600">
            {windowNodes(row)}
        </span>,
        <span key="attempts" className="text-[13px] tnum text-ink-600">
            {row.attempts}
        </span>,
        <Badge key="status" tone={row.tone}>{row.state_label}</Badge>,
        <div key="action" className="flex flex-col items-end gap-2">
            {rowControl(row)}
        </div>,
    ]);
}

/** Below `sm` the row is a card, so the conditions and their controls are on screen without sideways pan. */
function RegisterCard({ row }: { row: StudentExamRow }) {
    const control = rowControl(row);

    return (
        <li className="rounded-md border border-ink-100 p-4">
            <h3 className="font-semibold text-ink-800">{row.title}</h3>
            <p className="mt-0.5 text-[11px] text-ink-500">{row.course_code}</p>
            <dl className="mt-3 space-y-2 text-sm">
                <div className="flex items-start justify-between gap-3">
                    <dt className="text-ink-500">Window</dt>
                    <dd className="text-right">
                        <span className="tnum text-ink-600">
                            {windowNodes(row)}
                        </span>
                    </dd>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Attempts</dt>
                    <dd className="tnum text-ink-600">{row.attempts}</dd>
                </div>
                <div className="flex items-start justify-between gap-3">
                    <dt className="text-ink-500">Status</dt>
                    <dd>
                        <Badge tone={row.tone}>{row.state_label}</Badge>
                    </dd>
                </div>
            </dl>
            {control !== null && (
                <div className="mt-3 flex flex-col gap-2">
                    {control}
                </div>
            )}
        </li>
    );
}

/** The table and its card twin: the table hides below `sm`, the cards hide above it. */
function registerLists(rows: readonly StudentExamRow[]): ReactNode {
    return (
        <>
            <div className="hidden sm:block">
                <Table
                    caption={TABLE_LABEL}
                    columns={COLUMNS}
                    rows={registerCells(rows)}
                    rowKeys={rows.map((row) => row.id)}
                    scrollLabel={TABLE_LABEL}
                />
            </div>
            <ul className="space-y-3 sm:hidden">
                {rows.map((row) => (
                    <RegisterCard
                        key={row.id}
                        row={row}
                    />
                ))}
            </ul>
        </>
    );
}

/**
 * The hall's register. Every figure, word, tone and destination is the read model's, so a row can only offer
 * what the start endpoint would still accept and nothing is pre-disabled on a client guess. A row states the
 * conditions its paper runs under, because a learner cannot accept rules they have not been shown.
 */
export function ExamsRegister({ exams }: Pick<StudentExamsProps, 'exams'>) {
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
            {registerLists(exams.rows)}
        </Card>
    );
}
