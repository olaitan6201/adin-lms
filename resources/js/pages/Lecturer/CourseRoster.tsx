import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Progress } from '@/components/registry/RecordMeasures';
import { Action } from '@/components/ui/controls/Action';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type RosterRow = {
    id: string;
    name: string;
    matric: string;
    completion: number | null;
};

export default function CourseRoster({
    title,
    eyebrow,
    roster,
    links,
}: {
    title: string;
    eyebrow: string;
    roster: { total: number; rows: RosterRow[] };
    links: { workspace: string };
}) {
    const subtitle = `${roster.total} registered ${roster.total === 1 ? 'student' : 'students'}`;

    function cells(rows: RosterRow[]): ReactNode[][] {
        return rows.map((row) => [
            <span key="name" className="font-medium text-ink-800">
                {row.name}
            </span>,
            <span key="matric" className="font-mono text-[11.5px] text-ink-500">
                {row.matric}
            </span>,
            row.completion === null ? (
                <span key="completion" className="text-[13px] text-ink-400">
                    Not measured yet
                </span>
            ) : (
                <Progress key="completion" n={row.completion} label={`${row.name} material completion`} />
            ),
        ]);
    }

    return (
        <main>
            <Head title={`${title} · Roster`} />
            <PageHeader
                eyebrow={eyebrow}
                title={title}
                description="Every student registered in this offering, with their material completion."
                actions={
                    <Action icon="chevronLeft" href={links.workspace}>
                        Back to workspace
                    </Action>
                }
            />
            <Card title="Registered students" subtitle={subtitle}>
                <Table
                    columns={['Student', 'Matric', 'Material completion']}
                    rows={cells(roster.rows)}
                    rowKeys={roster.rows.map((row) => row.id)}
                    caption="Registered students"
                    scrollLabel="Registered students"
                    empty="No students are registered against this offering yet."
                />
            </Card>
        </main>
    );
}
