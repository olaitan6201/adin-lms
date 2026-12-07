import { Head } from '@inertiajs/react';
import { DownloadsCapabilityCard } from '@/components/student/DownloadsCapabilityCard';
import { DownloadsMaterialTable } from '@/components/student/DownloadsMaterialTable';
import { StatTile } from '@/components/ui/data-display/StatTile';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { InstallPortal } from '@/layouts/portal/InstallPortal';
import type { StudentClaimRow, StudentDownloadsData } from '@/types/student/downloads';

const HEADER_DESCRIPTION = 'Download published materials from your registered courses while you’re online.';
const CLOSING_NOTE = 'Open your browser’s downloads to find a saved file. If your lecturer replaces it, download the new version here. Copies on your device do not update automatically.';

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

/** The server sends the integers; only the English word belongs to the page. */
function fileFigure(count: number) {
    return `${count} ${count === 1 ? 'file' : 'files'}`;
}

function courseFigure(count: number) {
    return `Across ${count} ${count === 1 ? 'course' : 'courses'}`;
}

/**
 * The learner's download register. Nothing here stores or syncs anything: the two device tiles, the
 * `Saved` column, the offline badge and the per-row remove action of the prototype have no backing
 * table and no write path, so they are absent rather than zeroed.
 */
export default function Downloads({ materials, summary }: StudentDownloadsData) {
    return (
        <main>
            <Head title="Offline downloads" />
            <PageHeader
                eyebrow="Learning"
                title="Offline downloads"
                description={HEADER_DESCRIPTION}
                actions={<InstallPortal inPage />}
            />
            <div className="space-y-5">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <StatTile
                        label="Available to save"
                        value={fileFigure(summary.fileCount)}
                        figureLabel={courseFigure(summary.courseCount)}
                        icon="download"
                    />
                </div>
                <DownloadsMaterialTable
                    files={materials}
                    summary={summary}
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
