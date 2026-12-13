import { LearnerTime } from '@/components/calendar/LearnerTime';
import { StatTile } from '@/components/ui/data-display/StatTile';
import { courseFigure, fileFigure } from '@/components/student/DownloadsDeviceCells';
import { fileSize } from '@/lib/fileSize';
import type { SavedMaterialLibrary } from '@/components/student/useSavedMaterials';
import type { StudentDownloadsSummary } from '@/types/student/downloads';

/** The prototype's third tile is a reconciliation, not a sync: it names the last comparison it made. */
function checkedState(library: SavedMaterialLibrary): string {
    if (!library.supported) {
        return 'Not available in this browser';
    }
    if (library.entries.length === 0) {
        return 'Nothing saved yet';
    }
    if (library.outdated > 0) {
        return `${library.outdated} saved ${library.outdated === 1 ? 'copy' : 'copies'} need updating`;
    }
    if (library.unmatched > 0) {
        return `${library.unmatched} saved ${library.unmatched === 1 ? 'copy' : 'copies'} match no course file`;
    }

    return 'All saved copies current';
}

function savedValue(library: SavedMaterialLibrary): string {
    if (!library.supported) {
        return 'Not available';
    }
    if (!library.loaded) {
        return 'Checking…';
    }

    return fileFigure(library.entries.length);
}

function savedHint(library: SavedMaterialLibrary): string {
    if (library.bytes === 0) {
        return 'No space used yet';
    }

    return `${fileSize(library.bytes)} used`;
}

function checkedValue(library: SavedMaterialLibrary) {
    if (!library.supported || library.checkedAt === null) {
        return <span className="text-base text-ink-600">Not checked yet</span>;
    }

    return <LearnerTime instant={new Date(library.checkedAt).toISOString()} />;
}

/**
 * Three tiles with no invented figure: the first two count the device library and the server's own
 * summary, the third stamps the comparison this browser actually performed.
 */
export function DownloadsDeviceTiles({ summary, library }: {
    summary: StudentDownloadsSummary;
    library: SavedMaterialLibrary;
}) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <StatTile
                label="Saved on this device"
                value={savedValue(library)}
                figureLabel={library.supported ? savedHint(library) : undefined}
                icon="hardDrive"
            />
            <StatTile
                label="Available to save"
                value={fileFigure(summary.fileCount)}
                figureLabel={courseFigure(summary.courseCount)}
                icon="download"
            />
            <StatTile
                label="Last checked"
                value={checkedValue(library)}
                figureLabel={checkedState(library)}
                icon="clock"
            />
        </div>
    );
}
