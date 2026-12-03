import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerClassroomRecording } from '@/types/lecturer/classroom';

const COLUMNS = ['Recording', 'Module', 'Recorded'];

function recordingCells(rows: readonly LecturerClassroomRecording[]): ReactNode[][] {
    return rows.map((row) => [
        <div key="recording" className="flex min-w-0 items-center gap-2.5">
            <span
                className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500"
                aria-hidden="true"
            >
                <Icon name="video" className="size-4" />
            </span>
            <div className="min-w-0">
                <p className="font-medium text-ink-800">{row.title}</p>
                <p className="font-mono text-[11px] text-ink-400">{row.code}</p>
            </div>
        </div>,
        <span key="module" className="text-[13px] text-ink-600">
            {row.module}
        </span>,
        <span key="date" className="whitespace-nowrap text-[12.5px] text-ink-600">
            {row.date}
        </span>,
    ]);
}

export function ClassRecordings({ recordings }: { recordings: readonly LecturerClassroomRecording[] }) {
    return (
        <Section
            title="Class recordings"
            subtitle="Recordings attached to your classes, with the module each belongs to."
        >
            {recordings.length === 0 ? (
                <EmptyState
                    icon="play"
                    title="No class recordings yet"
                    description="A recording appears here once a class session has a recording attached to it."
                />
            ) : (
                <Table
                    columns={COLUMNS}
                    rows={recordingCells(recordings)}
                    rowKeys={recordings.map((recording) => recording.id)}
                    caption="Class recordings"
                    scrollLabel="Class recordings"
                />
            )}
        </Section>
    );
}
