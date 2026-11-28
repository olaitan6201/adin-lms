import type { ReactNode } from 'react';
import type { ReportTableData } from '@/types/reports/analytics';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';

type Cell = string | number;
type Family = 'faculty' | 'course' | 'attention' | 'progress';

function familyOf(columns: string[]): Family {
    if (columns.includes('Scope owner')) {
        return 'faculty';
    }

    if (columns.includes('Code')) {
        return 'course';
    }

    if (columns.includes('Missing work')) {
        return 'attention';
    }

    return 'progress';
}

function StudentCell({ value }: { value: Cell }) {
    const [name, matric] = String(value).split(' · ');
    return (
        <div className="min-w-0">
            <p className="truncate font-medium text-ink-800">{name}</p>
            {matric && <p className="truncate font-mono text-[11px] text-ink-400">{matric}</p>}
        </div>
    );
}

function facultyCell(column: string, value: Cell): ReactNode {
    if (column === 'Unit') {
        return <span className="font-medium text-ink-800">{value}</span>;
    }

    if (column === 'Scope owner') {
        return <span className="text-[13px] text-ink-600">{value}</span>;
    }

    if (column === 'Attendance below threshold') {
        return <span className="text-[13px] text-amber-700 tnum">{value}</span>;
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

function courseCell(column: string, value: Cell): ReactNode {
    if (column === 'Code') {
        return <span className="font-mono text-[12px] font-medium text-ink-700">{value}</span>;
    }

    if (column === 'Course') {
        return <span className="font-medium text-ink-800">{value}</span>;
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

function attentionCell(column: string, value: Cell): ReactNode {
    if (column === 'Student') {
        return <StudentCell value={value} />;
    }

    if (column === 'Course') {
        return <span className="text-[13px] text-ink-600">{value}</span>;
    }

    if (column === 'Last activity') {
        return <span className="text-[12.5px] text-ink-500">{value}</span>;
    }

    if (column === 'Attendance') {
        const urgent = Number(String(value).replace('%', '')) < 50;
        return (
            <span className={`text-[13px] font-semibold tnum ${urgent ? 'text-rose-700' : 'text-amber-700'}`}>
                {value}
            </span>
        );
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

function progressCell(column: string, value: Cell): ReactNode {
    if (column === 'Student') {
        return <StudentCell value={value} />;
    }

    if (column === 'Programme') {
        return <span className="text-[13px] text-ink-600">{value}</span>;
    }

    if (column === 'Level') {
        return <Badge tone="slate">{value}</Badge>;
    }

    if (column === 'GPA') {
        return <span className="text-[13px] font-semibold tnum">{value}</span>;
    }

    return <span className="text-[13px] tnum">{value}</span>;
}

const renderers: Record<Family, (column: string, value: Cell) => ReactNode> = {
    faculty: facultyCell,
    course: courseCell,
    attention: attentionCell,
    progress: progressCell,
};

export function ReportDataTable({ data }: { data: ReportTableData }) {
    const family = familyOf(data.columns);
    const render = renderers[family];
    const rows = data.rows.map((row) => row.map((value, index) => render(data.columns[index], value)));
    return (
        <Card title={data.title} subtitle={data.subtitle}>
            <Table columns={data.columns} rows={rows} />
        </Card>
    );
}