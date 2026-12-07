import { Meter } from '@/components/learning/Parts';
import type { SaveBatch } from '@/types/student/downloads';

function keptCount(batch: SaveBatch): number {
    return batch.done - batch.failures.length;
}

function headline(batch: SaveBatch): string {
    if (!batch.finished) {
        return `Saving ${batch.done + 1} of ${batch.total} · ${batch.current}`;
    }
    if (batch.failures.length === 0) {
        return `Saved ${keptCount(batch)} of ${batch.total} files on this device`;
    }

    return `Saved ${keptCount(batch)} of ${batch.total} files · ${batch.failures.length} could not be kept`;
}

/**
 * The panel's own closing sentence, so the toast and the card on screen cannot disagree about how many
 * files the device kept.
 */
export function batchNotice(run: SaveBatch): string {
    const kept = keptCount(run);
    if (run.failures.length === 0) {
        return `Saved ${kept} ${kept === 1 ? 'file' : 'files'} on this device.`;
    }
    if (kept === 0) {
        return `No file could be saved. ${run.failures[0]}`;
    }

    return `Saved ${kept} of ${run.total} files. ${run.failures.length} could not be kept.`;
}

/**
 * Visible progress for `Download all available`. The run stays on screen after it finishes so a partial
 * result is read, not missed: every file the device could not keep is named with its reason.
 */
export function DownloadsSaveBatch({ batch }: { batch: SaveBatch }) {
    const percent = Math.round((batch.done / batch.total) * 100);

    return (
        <div
            role="status"
            className="rounded-xl border border-ink-200 bg-ink-50/70 px-3.5 py-3"
        >
            <p className="text-[13px] font-semibold text-ink-800">{headline(batch)}</p>
            <div className="mt-2">
                <Meter
                    value={percent}
                    label={batch.finished ? 'Finished' : 'In progress'}
                    showValue
                />
            </div>
            {batch.failures.length > 0 && (
                <ul className="mt-2 space-y-1 text-[12.5px] text-rose-700">
                    {batch.failures.map((failure) => (
                        <li key={failure}>{failure}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}
