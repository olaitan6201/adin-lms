import type { ReactNode } from 'react';
import { Progress } from '@/components/registry/RecordMeasures';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceAttendance } from '@/types/lecturer/workspace';

const STATUS_TONES = { held: 'emerald', scheduled: 'sky', cancelled: 'slate' } as const;

function sessionCells(rows: WorkspaceAttendance['rows']): ReactNode[][] {
    return rows.map((row) => [
        <span key="title" className="font-medium text-ink-800">
            {row.title}
        </span>,
        <span key="date" className="text-[12.5px] text-ink-500">
            {row.date}
        </span>,
        <Badge key="status" tone={STATUS_TONES[row.status]}>
            {row.statusLabel}
        </Badge>,
        <span key="marked" className="tnum text-[13px]">
            {row.marked}
        </span>,
        <span key="present" className="tnum text-[13px]">
            {row.present}
        </span>,
        <span key="percentage" className="tnum text-[13px]">
            {row.percentage === null ? '—' : `${row.percentage}%`}
        </span>,
    ]);
}

export function AttendanceTab({ attendance }: { attendance: WorkspaceAttendance }) {
    return (
        <div className="space-y-5">
            <Card title="Attendance" subtitle="Register summary across the scheduled classes of this course">
                {attendance.percentage === null ? (
                    <p className="text-[13px] text-ink-500">
                        No attendance has been marked against the held sessions of this course yet.
                    </p>
                ) : (
                    <Progress n={Math.round(attendance.percentage)} label="Overall attendance" stacked />
                )}
            </Card>
            <Card title="Class sessions" subtitle="Marks recorded against each register">
                <Table
                    columns={['Session', 'Date', 'Status', 'Marked', 'Present', 'Attendance']}
                    rows={sessionCells(attendance.rows)}
                    rowKeys={attendance.rows.map((row) => row.id)}
                    caption="Class sessions"
                    scrollLabel="Class sessions"
                    empty="No class sessions have been scheduled for this course yet."
                />
            </Card>
        </div>
    );
}
