import { Link } from '@inertiajs/react';
import type { Archive, Recording } from '@/types/learning/study';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { StudyIcon } from './Parts';

export function Recordings({ archive }: { archive: Archive }) {
    const { openDrawer } = useWorkspaceOverlays();

    function showDetails(recording: Recording) {
        openDrawer({
            title: recording.title,
            description: `${recording.course} · ${recording.date} · ${recording.length}`,
            content: <p>No playback resource is available for this recording.</p>,
        });
    }

    function showTranscript(recording: Recording) {
        openDrawer({
            title: `Transcript: ${recording.title}`,
            description: `${recording.course} · ${recording.date}`,
            content: <p className="whitespace-pre-wrap break-words">{recording.transcript || 'No transcript has been provided.'}</p>,
        });
    }

    const rows = archive.recordings.map((recording) => [
        <div key="recording" className="flex items-center gap-2.5">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                <StudyIcon name="video" className="size-4" />
            </span>
            <div className="min-w-0">
                {recording.resourceUrl ? (
                    <Link className="block truncate font-medium text-ink-800 hover:underline" href={recording.resourceUrl}>
                        {recording.title}
                    </Link>
                ) : (
                    <button
                        type="button"
                        className="block w-full truncate text-left font-medium text-ink-800 hover:underline"
                        onClick={() => showDetails(recording)}
                    >
                        {recording.title}
                    </button>
                )}
                <p className="truncate text-[11px] text-ink-400">{recording.course} · {recording.date}</p>
            </div>
        </div>,
        <span key="length" className="font-mono text-[12px] text-ink-600">{recording.length}</span>,
        <span key="views" className="text-[13px] tnum">{recording.views}</span>,
        <div key="actions" className="flex justify-end gap-1.5">
            <button type="button" className="btn btn-outline btn-sm" onClick={() => showTranscript(recording)}>
                Transcript
            </button>
        </div>,
    ]);

    return (
        <Card
            className="[&_th:last-child]:w-[180px]"
            title="Recordings and asynchronous material"
            subtitle="Transcripts where captions are available"
        >
            <Table
                columns={['Recording', 'Length', 'Views', 'Actions']}
                rows={rows}
                rowKeys={archive.recordings.map((recording) => recording.id)}
                scrollLabel="Recordings and asynchronous material"
                empty="No recordings have been added."
            />
        </Card>
    );
}
