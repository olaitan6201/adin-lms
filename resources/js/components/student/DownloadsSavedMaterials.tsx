import { Section } from '@/components/overview/AdminOverviewSection';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { SavedCell, StatusCell } from '@/components/student/DownloadsDeviceCells';
import { RemoveCell } from '@/components/student/DownloadsSaveControl';
import { fileSize } from '@/lib/fileSize';
import type { SavedMaterial } from '@/lib/savedMaterials';
import type { RemoveRequest, SavedMaterialLibrary } from '@/components/student/useSavedMaterials';
import type { PendingMaterial, StudentDownloadFile } from '@/types/student/downloads';

const COLUMNS = ['Material', 'Size', 'Saved', 'Status', ''];
const TABLE_LABEL = 'Copies kept on this device';
const EMPTY_TITLE = 'Nothing saved on this device yet';
const EMPTY_BODY = 'Use Save for offline on a file above to keep it here. A saved copy stays until you remove it or clear this browser’s stored files.';
/** The row is still device truth, so an unlisted file says so instead of disappearing from the count. */
const UNLISTED = 'No longer offered by your courses';

function labelCell(entry: SavedMaterial, file: StudentDownloadFile | undefined) {
    return (
        <div
            key="material"
            className="min-w-0"
        >
            <p className="truncate font-medium text-ink-800">{file?.title ?? entry.filename}</p>
            <p className="truncate text-[11px] text-ink-500">{file?.course ?? UNLISTED}</p>
            <p className="truncate font-mono text-[11px] text-ink-500">{entry.filename}</p>
        </div>
    );
}

function sizeCell(entry: SavedMaterial) {
    return (
        <span
            key="size"
            className="text-[13px] tnum whitespace-nowrap"
        >
            {fileSize(entry.bytes)}
        </span>
    );
}

function rowCells(
    entry: SavedMaterial,
    files: readonly StudentDownloadFile[],
    pending: PendingMaterial | null,
    busy: boolean,
    onRemove: (request: RemoveRequest) => void,
) {
    const file = files.find((candidate) => candidate.materialId === entry.materialId);
    const stale = file !== undefined && file.revision !== entry.revision;
    const request: RemoveRequest = {
        rowId: entry.id,
        filename: entry.filename,
        materialId: entry.materialId,
        url: entry.url,
    };

    return [
        labelCell(entry, file),
        sizeCell(entry),
        <SavedCell key="saved" entry={entry} />,
        <StatusCell key="status" entry={entry} stale={stale} />,
        <RemoveCell
            key="remove"
            request={request}
            pending={pending}
            busy={busy}
            onRemove={onRemove}
        />,
    ];
}

/**
 * The device copies. A file the server stopped offering still occupies space until it is removed, so
 * the rows come from the library rather than from the register, and `Size` is the stored byte count.
 */
export function DownloadsSavedMaterials({ files, library, pending, busy, onRemove }: {
    files: readonly StudentDownloadFile[];
    library: SavedMaterialLibrary;
    pending: PendingMaterial | null;
    busy: boolean;
    onRemove: (request: RemoveRequest) => void;
}) {
    if (library.entries.length === 0) {
        return (
            <Section
                title="Saved materials"
                subtitle="Kept on this device until you remove them"
            >
                <EmptyState
                    icon="hardDrive"
                    title={EMPTY_TITLE}
                    description={EMPTY_BODY}
                />
            </Section>
        );
    }

    return (
        <Section
            title="Saved materials"
            subtitle="Kept on this device until you remove them"
        >
            <Table
                columns={COLUMNS}
                rows={library.entries.map((entry) => rowCells(entry, files, pending, busy, onRemove))}
                rowKeys={library.entries.map((entry) => entry.id)}
                caption={TABLE_LABEL}
                scrollLabel={TABLE_LABEL}
            />
        </Section>
    );
}
