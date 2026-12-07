import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { DownloadsCapabilityCard } from '@/components/student/DownloadsCapabilityCard';
import { DownloadsDeviceTiles } from '@/components/student/DownloadsDeviceTiles';
import { DownloadsMaterialTable } from '@/components/student/DownloadsMaterialTable';
import { DownloadsSaveBatch, batchNotice } from '@/components/student/DownloadsSaveBatch';
import { DownloadsSavedMaterials } from '@/components/student/DownloadsSavedMaterials';
import { useSavedMaterials } from '@/components/student/useSavedMaterials';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { InstallPortal } from '@/layouts/portal/InstallPortal';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { SaveBatch, PendingMaterial, StudentClaimRow, StudentDownloadFile, StudentDownloadsData } from '@/types/student/downloads';

const HEADER_DESCRIPTION = 'Saved materials stay on this device for low bandwidth study. Work you submit always needs a connection.';
const CLOSING_NOTE = 'Offline copies hold the material as it was when it was saved. Replacing a file on the server does not change a copy already on your device. A saved file still reaches you when the course server cannot answer, because this browser holds the bytes; opening this page needs a connection.';
const DEVICE_GAP = 'This browser will not keep files on the device, so nothing here can be marked saved and no copy is claimed. Ordinary downloads still work. The device library needs a secure address (https or localhost) and a browser that exposes Cache Storage.';
const NOTHING_RELEASED = 'There is nothing released for you to save yet. Files appear here once your lecturer allows download.';

/** Product copy, not illustrative records: each state is one the repository can point at. */
const MOBILE_CLAIMS: StudentClaimRow[] = [
    { label: 'Secure sign-in with the same credentials', state: 'Available' },
    { label: 'Open courses and download the released files', state: 'Available' },
    { label: 'Play lecture videos with captions', state: 'Where available' },
    { label: 'Submit assignments and view receipts', state: 'Available' },
    { label: 'Deadline and result notices in your inbox and email', state: 'Available' },
    { label: 'Join discussions and message staff', state: 'Available' },
    { label: 'Sit examinations where the device allows it', state: 'Device dependent' },
];

/**
 * `Target` is a commitment, not a completed pass: no keyboard, empty-state or contrast audit is
 * recorded for the portal, and the examination row is dropped rather than softened.
 */
const ACCESSIBILITY_CLAIMS: StudentClaimRow[] = [
    { label: 'Keyboard navigation across every screen', state: 'Target' },
    { label: 'Screen reader labels on controls and charts', state: 'Target' },
    { label: 'Text size control in the top bar', state: 'Available' },
    { label: 'Colour contrast checked against AA thresholds', state: 'Target' },
    { label: 'Captions and transcripts for recorded classes', state: 'Where available' },
];

/** A refused fetch is a network answer; a thrown Error carries the library's own reason. */
function failureReason(error: unknown): string {
    if (error instanceof TypeError) {
        return 'the course server could not be reached';
    }

    return error instanceof Error ? error.message : 'the browser refused to keep the file';
}

/**
 * The learner's download register and device library. Files are kept in this browser's Cache Storage
 * as `adin-saved-materials`, so the tiles, the `Saved` and `Status` columns, the saved-materials card
 * and the remove controls all read what the device actually holds and survive a reload. The list of
 * files stays the server's policy-filtered answer and `revision` is what the reconciliation compares.
 * Nothing here claims a copy the browser does not have, and the page still needs a connection to open:
 * the worker serves saved files, never the app shell or a page.
 */
export default function Downloads({ materials, summary }: StudentDownloadsData) {
    const { notify } = useWorkspaceOverlays();
    const library = useSavedMaterials(materials);
    const [pending, setPending] = useState<PendingMaterial | null>(null);
    const [batch, setBatch] = useState<SaveBatch | null>(null);
    const busy = pending !== null || (batch !== null && !batch.finished);

    async function saveOne(file: StudentDownloadFile) {
        setPending({ id: file.id, action: 'save' });
        try {
            await library.save(file);
            notify(`Saved ${file.filename} on this device.`);
        } catch (error) {
            notify(`Could not save ${file.filename} — ${failureReason(error)}.`, 'rose');
        } finally {
            setPending(null);
        }
    }

    async function removeOne(id: string) {
        const label = materials.find((file) => file.id === id)?.filename ?? 'Saved copy';
        setPending({ id, action: 'remove' });
        try {
            const released = await library.remove(id);
            const message = released
                ? `Removed ${label} from this device.`
                : `No saved copy of ${label} was on this device.`;
            notify(message, released ? 'sky' : 'amber');
        } catch (error) {
            notify(`Could not remove ${label} — ${failureReason(error)}.`, 'rose');
        } finally {
            setPending(null);
        }
    }

    async function saveAllAvailable() {
        if (busy) {
            return;
        }
        if (!library.supported) {
            notify(DEVICE_GAP, 'amber');
            return;
        }
        if (materials.length === 0) {
            notify(NOTHING_RELEASED, 'amber');
            return;
        }

        const run: SaveBatch = { done: 0, total: materials.length, current: '', failures: [], finished: false };
        setBatch({ ...run });
        for (const file of materials) {
            run.current = file.filename;
            try {
                await library.save(file);
            } catch (error) {
                run.failures = [...run.failures, `${file.filename} — ${failureReason(error)}`];
            }
            run.done += 1;
            setBatch({ ...run });
        }
        run.finished = true;
        setBatch({ ...run });
        notify(batchNotice(run), run.failures.length === 0 ? 'emerald' : 'amber');
    }

    return (
        <main>
            <Head title="Offline downloads" />
            <PageHeader
                eyebrow="Learning"
                title="Offline downloads"
                description={HEADER_DESCRIPTION}
                actions={(
                    <>
                        <InstallPortal inPage />
                        <button
                            type="button"
                            className="btn btn-primary"
                            disabled={busy || !library.supported}
                            onClick={() => void saveAllAvailable()}
                        >
                            <Icon name="download" className="size-4 shrink-0" />
                            <span>{busy ? 'Saving to this device…' : 'Download all available'}</span>
                        </button>
                    </>
                )}
            />
            <div className="space-y-5">
                <DownloadsDeviceTiles
                    summary={summary}
                    library={library}
                />
                {!library.supported && (
                    <Note tone="amber">
                        {DEVICE_GAP}
                    </Note>
                )}
                {batch && (
                    <DownloadsSaveBatch batch={batch} />
                )}
                {library.supported && (
                    <DownloadsSavedMaterials
                        files={materials}
                        library={library}
                        pending={pending}
                        busy={busy}
                        onRemove={(id) => void removeOne(id)}
                    />
                )}
                <DownloadsMaterialTable
                    files={materials}
                    summary={summary}
                    controls={{
                        library,
                        pending,
                        busy,
                        onSave: (file) => void saveOne(file),
                        onRemove: (id) => void removeOne(id),
                    }}
                />
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <DownloadsCapabilityCard
                        title="Mobile access"
                        subtitle="What the portal can do on a phone"
                        rows={MOBILE_CLAIMS}
                    />
                    <DownloadsCapabilityCard
                        title="Accessibility"
                        subtitle="Target: WCAG 2.2 level AA"
                        rows={ACCESSIBILITY_CLAIMS}
                    />
                </div>
                <Note tone="sky">
                    {CLOSING_NOTE}
                </Note>
            </div>
        </main>
    );
}
