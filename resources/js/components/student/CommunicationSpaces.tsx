import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Card } from '@/components/ui/layout/Card';
import { Section } from '@/components/overview/AdminOverviewSection';
import type { CommunicationSpace } from '@/types/student/communication';

type Props = {
    rows: readonly CommunicationSpace[];
    heading: string;
    subtitle: string;
    nameColumn: string;
    countColumn: string;
    emptyTitle: string;
    emptyBody: string;
    emptyIcon: string;
};

/** The row's door is the server's own href: no href means no control, never a link that would refuse the visit. */
function rowAction(row: CommunicationSpace): ReactNode {
    if (row.href === null) {
        return null;
    }

    return (
        <Action
            size="sm"
            href={row.href}
            aria-label={`Open ${row.name}`}
        >
            Open
        </Action>
    );
}

/** The prototype's four columns: the space with its course beneath it, its counts, its last activity, its door. */
function spaceCells(rows: readonly CommunicationSpace[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="name" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{row.name}</p>
            <p className="truncate text-[11px] text-ink-500">{row.code}</p>
        </div>,
        <span key="count" className="text-[13px] tnum">{row.count}</span>,
        <span key="posts" className="text-[13px] tnum">{row.posts}</span>,
        <span key="last" className="text-[12.5px] text-ink-500">{row.last}</span>,
        <div key="action" className="flex justify-end">
            {rowAction(row)}
        </div>,
    ]);
}

/** Below `sm` the row becomes a card, so no learner scrolls sideways to find the space they are in. */
function SpaceCard({ row, countColumn }: { row: CommunicationSpace; countColumn: string }) {
    const action = rowAction(row);

    return (
        <li className="rounded-md border border-ink-100 p-4">
            <h3 className="font-semibold text-ink-800">{row.name}</h3>
            <p className="mt-0.5 text-[11px] text-ink-500">{row.code}</p>
            <dl className="mt-3 space-y-2 text-sm">
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">{countColumn}</dt>
                    <dd className="tnum">{row.count}</dd>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Posts</dt>
                    <dd className="tnum">{row.posts}</dd>
                </div>
                <div className="flex items-start justify-between gap-3">
                    <dt className="text-ink-500">Last activity</dt>
                    <dd className="text-right text-[12.5px] text-ink-500">{row.last}</dd>
                </div>
            </dl>
            {action !== null && (
                <div className="mt-3">
                    {action}
                </div>
            )}
        </li>
    );
}

/** The table and its card twin: the table hides below `sm`, the cards hide above it. */
function spaceLists(props: Props): ReactNode {
    const { rows, heading, countColumn } = props;

    return (
        <>
            <div className="hidden sm:block">
                <Table
                    columns={[props.nameColumn, countColumn, 'Posts', 'Last activity', '']}
                    rows={spaceCells(rows)}
                    rowKeys={rows.map((row) => row.id)}
                    caption={heading}
                    scrollLabel={heading}
                />
            </div>
            <ul className="space-y-3 sm:hidden">
                {rows.map((row) => (
                    <SpaceCard
                        key={row.id}
                        row={row}
                        countColumn={countColumn}
                    />
                ))}
            </ul>
        </>
    );
}

/** An empty pane swaps both lists for the honest card: its words say what would have filled it. */
export function CommunicationSpaces(props: Props) {
    if (props.rows.length === 0) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    icon={props.emptyIcon}
                    title={props.emptyTitle}
                    description={props.emptyBody}
                />
            </Card>
        );
    }

    return (
        <Section
            title={props.heading}
            subtitle={props.subtitle}
        >
            {spaceLists(props)}
        </Section>
    );
}
