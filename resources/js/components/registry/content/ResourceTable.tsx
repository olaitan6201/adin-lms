import type { ReactNode } from 'react';
import { Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { releaseLabels, releaseTones, type ContentResource } from '@/types/registry/content';

export function ResourceTable({
    resources,
    onAdd,
    onOpen,
    lead,
}: {
    resources: ContentResource[];
    onAdd: () => void;
    onOpen: (resource: ContentResource) => void;
    lead?: ReactNode;
}) {
    return (
        <Records
            tableClass="[&_th:last-child]:w-[130px] [&_td:last-child]:text-right"
            title="Resource register"
            subtitle={`${resources.length} files, links and texts attached across the lessons`}
            rowKeys={resources.map((resource) => resource.id)}
            actions={
                <Action
                    size="sm"
                    icon="upload"
                    variant="primary"
                    onClick={onAdd}
                >
                    Attach resource
                </Action>
            }
            columns={['Resource', 'Lesson', 'Type', 'Version', 'Updated', 'State', '']}
            rows={resources.map((resource) => [
                <span key="title" className="font-medium text-ink-800">
                    {resource.title}
                </span>,
                <span key="lesson" className="text-[13px] text-ink-600">
                    {resource.lesson}
                </span>,
                <span key="type" className="font-mono text-[11.5px] text-ink-500">
                    {resource.type}
                    {resource.size ? ` · ${resource.size}` : ''}
                </span>,
                <span key="version" className="text-[13px] tnum">
                    {resource.version ?? '—'}
                </span>,
                <span key="updated" className="text-[13px] text-ink-500">
                    {resource.updated ?? 'No revision'}
                </span>,
                status(releaseLabels[resource.state] ?? resource.state, releaseTones[resource.state]),
                <div key="actions" className="flex justify-end gap-1.5">
                    <Action size="sm" onClick={() => onOpen(resource)}>
                        Versions
                    </Action>
                </div>,
            ])}
        >
            {lead}
        </Records>
    );
}
