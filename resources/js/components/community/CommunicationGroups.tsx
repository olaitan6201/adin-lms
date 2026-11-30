import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { CreationHint } from '@/components/community/CommunicationHint';
import { Table } from '@/components/ui/data-display/Table';
import type { GroupRow } from './CommunicationTypes';

export function GroupsPanel({ groups, columns }: { groups: GroupRow[]; columns: string[] }) {
    return (
        <Card
            title="Groups"
            subtitle="Course groups, their members and the space each one works in"
            actions={(
                <>
                    <Badge tone="emerald">{`${groups.length} groups`}</Badge>
                    <CreationHint>
                        New groups are formed on a course board, because a group belongs to one offering.
                    </CreationHint>
                </>
            )}
        >
            <Table
                caption="Study groups"
                scrollLabel="Study groups table"
                columns={columns}
                rowKeys={groups.map((group) => group.id)}
                empty="No study groups have been formed yet."
                rows={groups.map(groupCells)}
            />
        </Card>
    );
}

/** Group file spaces are not modelled in this platform, so the file column is absent. */
function groupCells(group: GroupRow): ReactNode[] {
    return [
        (
            <div key="group" className="min-w-0">
                <p className="truncate text-[13px] font-medium text-ink-800">{group.name}</p>
                <p className="truncate text-[11.5px] text-ink-400">{group.course}</p>
            </div>
        ),
        <span key="members" className="text-[12.5px] text-ink-600">{`${group.members} members`}</span>,
        <span key="forums" className="text-[13px] tnum">{group.forums}</span>,
        <span key="posts" className="text-[13px] tnum">{group.posts}</span>,
        <span key="last" className="text-[12.5px] text-ink-500">{group.last_post}</span>,
    ];
}
