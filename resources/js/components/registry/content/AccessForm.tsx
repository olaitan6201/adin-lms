import { status } from '@/components/registry/Records';
import { Card } from '@/components/ui/layout/Card';
import {
    releaseLabels,
    releaseTones,
    type ContentResourceDetail,
    type ContentRevision,
} from '@/types/registry/content';
import { DeskSelect, DeskText } from './Fields';

const downloads = [
    { value: '1', label: 'Allow download' },
    { value: '0', label: 'View only in the reader' },
];

function RevisionRow({ revision, latest }: { revision: ContentRevision; latest: boolean }) {
    return (
        <li className="flex items-start justify-between gap-3 py-3">
            <div>
                <p className="text-[13px] font-medium text-ink-800">
                    {`v${revision.revision}${latest ? ' · current' : ''}`}
                </p>
                <p className="mt-0.5 text-xs text-ink-500">
                    {[revision.date, revision.author, revision.size].filter(Boolean).join(' · ')}
                </p>
            </div>
            {revision.link === null ? (
                <span className="text-[12px] text-ink-400">{revision.transcript ? 'Text only' : 'No file'}</span>
            ) : (
                <a className="btn btn-outline btn-sm" href={revision.link}>
                    Download
                </a>
            )}
        </li>
    );
}

export function AccessForm({ detail }: { detail: ContentResourceDetail }) {
    return (
        <>
            <Card
                title="Version history"
                subtitle={`${detail.revisions.length} revision(s) kept for audit`}
            >
                <ul className="divide-y divide-ink-100">
                    {detail.revisions.map((revision, index) => (
                        <RevisionRow
                            key={revision.revision}
                            revision={revision}
                            latest={index === 0}
                        />
                    ))}
                </ul>
            </Card>
            <Card title="Access and downloads">
                <div className="space-y-3">
                    <div className="flex items-center gap-2 text-[13px] text-ink-600">
                        Release state
                        {status(releaseLabels[detail.state] ?? detail.state, releaseTones[detail.state])}
                    </div>
                    <DeskSelect
                        name="download_allowed"
                        label="Download"
                        value={detail.access.downloadAllowed ? '1' : '0'}
                        options={downloads}
                    />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <DeskText
                            name="opens_at"
                            label="Available from"
                            type="datetime-local"
                            value={detail.access.opensAt}
                        />
                        <DeskText
                            name="closes_at"
                            label="Available until"
                            type="datetime-local"
                            value={detail.access.closesAt}
                        />
                    </div>
                </div>
            </Card>
        </>
    );
}
