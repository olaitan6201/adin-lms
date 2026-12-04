import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { AttendanceRegisterRow, AttendanceState } from '@/types/lecturer/attendance';
import { AttendanceReportLink } from './AttendanceReportLink';

const stateTones: Record<AttendanceState, { label: string; tone: string }> = {
    closed: { label: 'Closed', tone: 'emerald' },
    open: { label: 'Open', tone: 'amber' },
    scheduled: { label: 'Scheduled', tone: 'slate' },
};

function stateBadge(state: AttendanceState) {
    const { label, tone } = stateTones[state];

    return <Badge tone={tone}>{label}</Badge>;
}

function cells(rows: readonly AttendanceRegisterRow[], open: (row: AttendanceRegisterRow) => void): ReactNode[][] {
    return rows.map((row) => [
        <div key="class" className="min-w-0">
            <p className="truncate font-medium text-ink-800">{row.title}</p>
            <p className="truncate font-mono text-[11px] text-ink-400">
                {row.course} · {row.date} · {row.time}
            </p>
        </div>,
        <Badge key="method" tone={row.methodTone === 'qr' ? 'sky' : 'slate'}>
            {row.method}
        </Badge>,
        <span key="present" className="tnum text-[13px] text-brand-700">{row.present}</span>,
        <span key="absent" className="tnum text-[13px] text-ink-500">{row.absent}</span>,
        <span
            key="late"
            className="tnum text-[13px] text-amber-700"
            title="Late is not recorded by this attendance source."
        >
            —
        </span>,
        <span key="state">{stateBadge(row.state)}</span>,
        <div key="action" className="flex justify-end">
            <Action
                size="sm"
                aria-label={`${row.action} ${row.title}`}
                onClick={() => open(row)}
            >
                {row.action}
            </Action>
        </div>,
    ]);
}

interface RegistersProps {
    rows: AttendanceRegisterRow[];
    weekCount: number;
    report: string;
    open: (row: AttendanceRegisterRow) => void;
}

export function ClassRegisters({ rows, weekCount, report, open }: RegistersProps) {
    const weekLabel = `${weekCount} ${weekCount === 1 ? 'session' : 'sessions'} this week`;

    return (
        <Card
            title="Class registers"
            subtitle="One register per scheduled class, with the source of the mark recorded"
            actions={
                <>
                    <Badge tone="slate">{weekLabel}</Badge>
                    <AttendanceReportLink href={report} small />
                </>
            }
        >
            <Table
                columns={['Class', 'Method', 'Present', 'Absent', 'Late', 'State', '']}
                rows={cells(rows, open)}
                rowKeys={rows.map((row) => row.id)}
                caption="Class registers"
                scrollLabel="Class registers"
                empty="No class is scheduled for this offering yet."
            />
        </Card>
    );
}
