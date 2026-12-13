import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { SavedCell, StatusCell } from '@/components/student/DownloadsDeviceCells';
import { DownloadCell, SaveControl } from '@/components/student/DownloadsSaveControl';
import { fileSize } from '@/lib/fileSize';
import type { SavedMaterial } from '@/lib/savedMaterials';
import type { RemoveRequest, SavedMaterialLibrary } from '@/components/student/useSavedMaterials';
import type {
    PendingMaterial,
    StudentDownloadFile,
    StudentDownloadsSummary,
} from '@/types/student/downloads';

const DEVICE_COLUMNS = ['Material', 'Size', 'Saved', 'Status', ''];
const PLAIN_COLUMNS = ['Material', 'Size', ''];
/** Never repeats the card title's wording, so the heading and the region locators stay distinct. */
const TABLE_LABEL = 'Course files you can download';
const RELEASED_EMPTY_TITLE = 'No files are released for download yet';
const RELEASED_EMPTY_BODY = 'Your lecturers choose whether each file can be downloaded. Files marked allowed appear here as soon as their lesson opens.';
const REGISTER_EMPTY_TITLE = 'No files are available to download yet';
const REGISTER_EMPTY_BODY = 'Registration is recorded by your faculty. Once you are registered, files your lecturers allow for download appear here.';

/** The row's whole write surface: what the device holds, what is in flight and who may change it. */
export type RegisterControls = {
    library: SavedMaterialLibrary;
    pending: PendingMaterial | null;
    /** Any device write in progress, including a batch, so two writes never overlap. */
    busy: boolean;
    onSave: (file: StudentDownloadFile) => void;
    onRemove: (request: RemoveRequest) => void;
};

function materialCell(file: StudentDownloadFile) {
    return (
        <div
            key="material"
            className="min-w-0"
        >
            <p className="truncate font-medium text-ink-800">{file.title}</p>
            <p className="truncate text-[11px] text-ink-500">{file.course}</p>
            <p className="truncate font-mono text-[11px] text-ink-500">{file.filename}</p>
        </div>
    );
}

function sizeCell(file: StudentDownloadFile) {
    return (
        <span
            key="size"
            className="text-[13px] tnum whitespace-nowrap"
        >
            {fileSize(file.bytes)}
        </span>
    );
}

/**
 * The row's write controls. When this browser cannot keep files, only the ordinary download is
 * offered: a `Save for offline` button that could not save would be a lie on the screen.
 */
function actionCell(file: StudentDownloadFile, entry: SavedMaterial | undefined, controls: RegisterControls) {
    if (!controls.library.supported) {
        return (
            <div className="flex justify-end">
                <DownloadCell file={file} />
            </div>
        );
    }

    return (
        <SaveControl
            file={file}
            entry={entry}
            pending={controls.pending}
            busy={controls.busy}
            onSave={controls.onSave}
            onRemove={controls.onRemove}
        />
    );
}

function rowCells(file: StudentDownloadFile, controls: RegisterControls): ReactNode[] {
    const { library } = controls;
    const entry = library.supported ? library.entryFor(file.materialId) : undefined;
    const cells = [materialCell(file), sizeCell(file)];
    if (library.supported) {
        cells.push(<SavedCell key="saved" entry={entry} />);
        cells.push(<StatusCell key="status" entry={entry} stale={entry !== undefined && entry.revision !== file.revision} />);
    }
    cells.push(actionCell(file, entry, controls));

    return cells;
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

function registerBody(files: readonly StudentDownloadFile[], summary: StudentDownloadsSummary, controls: RegisterControls) {
    if (summary.fileCount === 0) {
        return emptyLibrary(summary.courseCount);
    }

    return (
        <Table
            columns={controls.library.supported ? DEVICE_COLUMNS : PLAIN_COLUMNS}
            rows={files.map((file) => rowCells(file, controls))}
            rowKeys={files.map((file) => file.id)}
            caption={TABLE_LABEL}
            scrollLabel={TABLE_LABEL}
        />
    );
}

/**
 * The materials register. Every row already passed `download_allowed`, release, validation and the
 * on-disk check, so there is no per-row availability state to invent. `Saved` and `Status` are read
 * from this browser's own library and the row control writes to it; where the browser cannot keep
 * files, those columns are left off rather than filled with `Not saved` beside a control that cannot
 * work.
 */
export function DownloadsMaterialTable({ files, summary, controls }: {
    files: readonly StudentDownloadFile[];
    summary: StudentDownloadsSummary;
    controls: RegisterControls;
}) {
    return (
        <Section
            title="Available to download"
            subtitle="Released files from the courses you are registered for."
        >
            {registerBody(files, summary, controls)}
        </Section>
    );
}
