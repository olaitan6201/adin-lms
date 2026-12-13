import type { RemoveRequest } from '@/components/student/useSavedMaterials';
import type { SavedMaterial } from '@/lib/savedMaterials';
import type { PendingMaterial, StudentDownloadFile } from '@/types/student/downloads';

/** True while the screen is writing this exact file to, or deleting it from, the device library. */
function occupied(pending: PendingMaterial | null, id: string, action: PendingMaterial['action']) {
    return pending !== null && pending.id === id && pending.action === action;
}

function saveLabel(stale: boolean, saving: boolean): string {
    if (saving) {
        return 'Saving…';
    }

    return stale ? 'Update copy' : 'Save for offline';
}

/**
 * A plain anchor rather than `Action`: `Action` renders an Inertia `Link` whenever `href` is set, and
 * an Inertia visit cannot stream a file. The house shape is
 * `components/lecturer/attendance/AttendanceReportLink.tsx`.
 */
export function DownloadCell({ file }: { file: StudentDownloadFile }) {
    return (
        <a
            className="btn btn-outline btn-sm"
            download
            href={file.download}
            aria-label={`Download ${file.filename} for ${file.course}`}
        >
            Download
        </a>
    );
}

/**
 * Releases one material's copies from this browser. The register row and the device row each name
 * themselves as the row in flight, because a device entry the current register no longer lists still
 * has to be removable.
 */
export function RemoveCell({ request, pending, busy, onRemove }: {
    request: RemoveRequest;
    pending: PendingMaterial | null;
    busy: boolean;
    onRemove: (request: RemoveRequest) => void;
}) {
    return (
        <button
            type="button"
            className="btn btn-ghost btn-sm"
            disabled={busy}
            onClick={() => onRemove(request)}
            aria-label={`Remove ${request.filename} from this device`}
        >
            {occupied(pending, request.rowId, 'remove') ? 'Removing…' : 'Remove'}
        </button>
    );
}

function SaveCell({ file, stale, pending, busy, onSave }: {
    file: StudentDownloadFile;
    stale: boolean;
    pending: PendingMaterial | null;
    busy: boolean;
    onSave: (file: StudentDownloadFile) => void;
}) {
    return (
        <button
            type="button"
            className="btn btn-outline btn-sm"
            disabled={busy}
            onClick={() => onSave(file)}
            aria-label={stale
                ? `Update the saved copy of ${file.filename} on this device`
                : `Save ${file.filename} on this device for offline use`}
        >
            {saveLabel(stale, occupied(pending, file.id, 'save'))}
        </button>
    );
}

/** True when the server offers this file at a revision other than the one the device holds. */
function isStale(file: StudentDownloadFile, entry: SavedMaterial | undefined): boolean {
    return entry !== undefined && entry.revision !== file.revision;
}

/**
 * The register row's write controls. A file already on the device is removed rather than saved twice,
 * and a copy of a replaced file keeps both controls so the `Needs updating` badge has an answer.
 */
export function SaveControl({ file, entry, pending, busy, onSave, onRemove }: {
    file: StudentDownloadFile;
    entry: SavedMaterial | undefined;
    pending: PendingMaterial | null;
    busy: boolean;
    onSave: (file: StudentDownloadFile) => void;
    onRemove: (request: RemoveRequest) => void;
}) {
    const stale = isStale(file, entry);
    const request: RemoveRequest = {
        rowId: file.id,
        filename: file.filename,
        materialId: file.materialId,
        url: file.download,
    };

    return (
        <div className="flex flex-wrap justify-end gap-2">
            {entry && (
                <RemoveCell
                    request={request}
                    pending={pending}
                    busy={busy}
                    onRemove={onRemove}
                />
            )}
            {(!entry || stale) && (
                <SaveCell
                    file={file}
                    stale={stale}
                    pending={pending}
                    busy={busy}
                    onSave={onSave}
                />
            )}
            <DownloadCell file={file} />
        </div>
    );
}
