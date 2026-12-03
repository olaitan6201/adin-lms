import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceResourceRow } from '@/types/lecturer/workspace';

const ACCESS_TONES: Record<string, string> = {
    published: 'emerald',
    scheduled: 'sky',
    restricted: 'amber',
    draft: 'amber',
};

function subtitle(row: WorkspaceResourceRow): string {
    return row.size ? `${row.type} · ${row.size}` : row.type;
}

function resourceCells(
    rows: readonly WorkspaceResourceRow[],
    onManage: (row: WorkspaceResourceRow) => void,
): ReactNode[][] {
    return rows.map((row) => [
        <div key="resource" className="flex items-center gap-2.5">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                <Icon name="document" className="size-4" />
            </span>
            <div className="min-w-0">
                <p className="truncate font-medium text-ink-800">{row.title}</p>
                <p className="truncate text-[11px] text-ink-400">{subtitle(row)}</p>
            </div>
        </div>,
        <Badge key="version" tone="slate">
            {row.version ?? '—'}
        </Badge>,
        <Badge key="access" tone={ACCESS_TONES[row.state] ?? 'slate'}>
            {row.stateLabel}
        </Badge>,
        <span key="updated" className="text-[12.5px] text-ink-500">
            {row.updated}
        </span>,
        <div key="actions" className="flex justify-end">
            <Action size="sm" onClick={() => onManage(row)}>
                Manage
            </Action>
        </div>,
    ]);
}

export function ResourcesTab({
    rows,
    onUpload,
    onManage,
}: {
    rows: WorkspaceResourceRow[];
    onUpload: () => void;
    onManage: (row: WorkspaceResourceRow) => void;
}) {
    return (
        <Card
            title="Resources"
            subtitle="Files, links and embeds attached to this course"
            actions={
                <Action size="sm" icon="upload" onClick={onUpload}>
                    Upload resource
                </Action>
            }
        >
            <Table
                columns={['Resource', 'Version', 'Access', 'Updated', '']}
                rows={resourceCells(rows, onManage)}
                rowKeys={rows.map((row) => row.id)}
                caption="Course resources"
                scrollLabel="Course resources"
                empty="No resources have been attached to this course yet."
            />
        </Card>
    );
}
