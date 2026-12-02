import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { releaseLabels, releaseTones, type ContentResource } from '@/types/registry/content';

export function ResourceTable({
    resources,
    limitMib,
    onAdd,
    onOpen,
    lead,
}: {
    resources: ContentResource[];
    limitMib: number | null;
    onAdd: () => void;
    onOpen: (resource: ContentResource) => void;
    lead?: ReactNode;
}) {
    return (
        <Records
            tableClass="[&_th:last-child]:w-[110px] [&_td:last-child]:text-right"
            title="Resources"
            subtitle="Files, links and embeds attached to the course with their access rule"
            rowKeys={resources.map((resource) => resource.id)}
            actions={
                <>
                    {limitMib !== null && <Badge tone="slate">{`Upload limit ${limitMib} MiB`}</Badge>}
                    <Action
                        size="sm"
                        icon="upload"
                        variant="primary"
                        onClick={onAdd}
                    >
                        Upload resource
                    </Action>
                </>
            }
            columns={['Resource', 'Version', 'Updated', 'Access', '']}
            rows={resources.map((resource) => [
                <div key="resource" className="flex items-center gap-2.5">
                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                        <Icon name="document" className="h-4 w-4" />
                    </span>
                    <div className="min-w-0">
                        <p className="truncate font-medium text-ink-800">{resource.title}</p>
                        <p className="truncate text-[11px] text-ink-400">
                            {[resource.type, resource.size, resource.lesson].filter(Boolean).join(' · ')}
                        </p>
                    </div>
                </div>,
                <Badge key="version" tone={resource.version === null ? 'slate' : 'sky'}>
                    {resource.version ?? '—'}
                </Badge>,
                <span key="updated" className="text-[13px] text-ink-500">
                    {resource.updated ?? 'No revision'}
                </span>,
                status(releaseLabels[resource.state] ?? resource.state, releaseTones[resource.state]),
                <Action key="versions" size="sm" onClick={() => onOpen(resource)}>
                    Versions
                </Action>,
            ])}
        >
            {lead}
        </Records>
    );
}
