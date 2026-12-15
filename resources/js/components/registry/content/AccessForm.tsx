import { status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import {
    releaseLabels,
    releaseTones,
    type ContentResourceDetail,
    type ContentRevision,
} from '@/types/registry/content';
import { DeskSelect, DeskText } from './Fields';

const downloads = [
    { value: '1', label: 'Allow download of the document' },
    { value: '0', label: 'View only in the reader' },
];

const DOWNLOAD_HINT =
    'This setting covers the attached document. Lecture video and audio always stream in the reader and can never be saved by a learner, whichever option is set here.';

function revisionSource(revision: ContentRevision): string {
    if (revision.external) {
        return 'External link';
    }

    return revision.transcript ? 'Text only' : 'No file';
}

function RevisionRow({
    revision,
    latest,
    onRestore,
}: {
    revision: ContentRevision;
    latest: boolean;
    onRestore?: (revision: ContentRevision) => void;
}) {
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
            <div className="flex items-center gap-2">
                {!latest && revision.restore !== null && onRestore && (
                    <Action size="sm" onClick={() => onRestore(revision)}>
                        Restore
                    </Action>
                )}
                {revision.link === null ? (
                    <span className="text-[12px] text-ink-400">{revisionSource(revision)}</span>
                ) : (
                    <a className="btn btn-outline btn-sm" href={revision.link}>
                        Download
                    </a>
                )}
            </div>
        </li>
    );
}

export function AccessForm({
    detail,
    onNewVersion,
    onRestore,
}: {
    detail: ContentResourceDetail;
    onNewVersion?: () => void;
    onRestore?: (revision: ContentRevision) => void;
}) {
    return (
        <>
            <Card
                title="Version history"
                subtitle={`${detail.revisions.length} revision(s) kept for audit`}
                actions={
                    detail.revision !== null && onNewVersion ? (
                        <Action size="sm" icon="upload" onClick={onNewVersion}>
                            New version
                        </Action>
                    ) : undefined
                }
            >
                <ul className="divide-y divide-ink-100">
                    {detail.revisions.map((revision, index) => (
                        <RevisionRow
                            key={revision.revision}
                            revision={revision}
                            latest={index === 0}
                            onRestore={onRestore}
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
                        label="Document downloads"
                        value={detail.access.downloadAllowed ? '1' : '0'}
                        options={downloads}
                    />
                    <p className="hint">{DOWNLOAD_HINT}</p>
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
