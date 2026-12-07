import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentDownloadFile, StudentDownloadsSummary } from '@/types/student/downloads';

const COLUMNS = ['Material', 'Size', ''];
/** Never repeats the card title's wording, so the heading and the region locators stay distinct. */
const TABLE_LABEL = 'Course files you can download';
const RELEASED_EMPTY_TITLE = 'No files are released for download yet';
const RELEASED_EMPTY_BODY = 'Your lecturers choose whether each file can be downloaded. Files marked allowed appear here as soon as their lesson opens.';
const REGISTER_EMPTY_TITLE = 'No files are available to download yet';
const REGISTER_EMPTY_BODY = 'Registration is recorded by your faculty. Once you are registered, files your lecturers allow for download appear here.';

/** The page's shipped decimal helper, kept verbatim: 860 000 bytes reads `0.9 MB`, not `860 KB`. */
function fileSize(bytes: number): string {
    if (bytes < 1000) {
        return `${bytes} B`;
    }

    return bytes < 1_000_000 ? `${(bytes / 1000).toFixed(1)} kB` : `${(bytes / 1_000_000).toFixed(1)} MB`;
}

/**
 * A plain anchor rather than `Action`: `Action` renders an Inertia `Link` whenever `href` is set,
 * and an Inertia visit cannot stream a file. The house shape is
 * `components/lecturer/attendance/AttendanceReportLink.tsx`.
 */
function downloadCell(file: StudentDownloadFile) {
    return (
        <div className="flex justify-end">
            <a
                className="btn btn-outline btn-sm"
                download
                href={file.download}
                aria-label={`Download ${file.filename} for ${file.course}`}
            >
                Download
            </a>
        </div>
    );
}

function materialCells(files: readonly StudentDownloadFile[]): ReactNode[][] {
    return files.map((file) => [
        <div
            key="material"
            className="min-w-0"
        >
            <p className="truncate font-medium text-ink-800">{file.title}</p>
            <p className="truncate text-[11px] text-ink-500">{file.course}</p>
            <p className="truncate font-mono text-[11px] text-ink-500">{file.filename}</p>
        </div>,
        <span
            key="size"
            className="text-[13px] tnum whitespace-nowrap"
        >
            {fileSize(file.bytes)}
        </span>,
        downloadCell(file),
    ]);
}

/**
 * Both empties name what is absent and who populates it. The controller derives `courseCount` from
 * the authorised rows, so an empty library reports `0` and takes the registration branch today; the
 * released branch becomes live the moment the backend counts registrations instead of files. Neither
 * number is ever re-derived from `materials` here.
 */
function emptyLibrary(courseCount: number) {
    if (courseCount > 0) {
        return (
            <EmptyState
                icon="download"
                title={RELEASED_EMPTY_TITLE}
                description={RELEASED_EMPTY_BODY}
            />
        );
    }

    return (
        <EmptyState
            icon="download"
            title={REGISTER_EMPTY_TITLE}
            description={REGISTER_EMPTY_BODY}
        />
    );
}

function registerBody(files: readonly StudentDownloadFile[], summary: StudentDownloadsSummary) {
    if (summary.fileCount === 0) {
        return emptyLibrary(summary.courseCount);
    }

    return (
        <Table
            columns={COLUMNS}
            rows={materialCells(files)}
            rowKeys={files.map((file) => file.id)}
            caption={TABLE_LABEL}
            scrollLabel={TABLE_LABEL}
        />
    );
}

/**
 * The materials register. Every row already passed `download_allowed`, release, validation and the
 * on-disk check, so there is no per-row status column and no disabled state to invent here.
 */
export function DownloadsMaterialTable({ files, summary }: {
    files: readonly StudentDownloadFile[];
    summary: StudentDownloadsSummary;
}) {
    return (
        <Section
            title="Available to download"
            subtitle="Released files from the courses you are registered for."
        >
            {registerBody(files, summary)}
        </Section>
    );
}
