import { LearnerTime } from '@/components/calendar/LearnerTime';
import { Badge } from '@/components/ui/data-display/Badge';
import type { SavedMaterial } from '@/lib/savedMaterials';

/** The server sends integers; only the English word belongs to the page. */
export function fileFigure(count: number): string {
    return `${count} ${count === 1 ? 'file' : 'files'}`;
}

export function courseFigure(count: number): string {
    return `Across ${count} ${count === 1 ? 'course' : 'courses'}`;
}

/** `—` is the honest answer for a file the device does not hold; a blank cell reads as withheld data. */
export function SavedCell({ entry }: { entry: SavedMaterial | undefined }) {
    if (!entry) {
        return <span className="text-[13px] text-ink-400">—</span>;
    }

    return (
        <LearnerTime
            instant={new Date(entry.savedAt).toISOString()}
            className="text-[12.5px] text-ink-500 tnum whitespace-nowrap"
        />
    );
}

/**
 * The tone follows the measured state, so colour never carries it alone (WCAG SC 1.4.1). A copy of a
 * replaced file still reads `Available offline` — those bytes are on the device — and says it is stale.
 */
export function StatusCell({ entry, stale }: {
    entry: SavedMaterial | undefined;
    stale: boolean;
}) {
    if (!entry) {
        return <Badge tone="slate">Not saved</Badge>;
    }

    return (
        <span className="flex flex-wrap items-center gap-1.5">
            <Badge tone="emerald">Available offline</Badge>
            {stale && <Badge tone="amber">Needs updating</Badge>}
        </span>
    );
}
