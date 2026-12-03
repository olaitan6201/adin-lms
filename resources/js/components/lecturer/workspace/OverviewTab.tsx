import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { AttentionRow, ProgressRow, StudentRow } from './OverviewLists';
import type { WorkspaceOverview, WorkspaceTabId } from '@/types/lecturer/workspace';

export function OverviewTab({
    overview,
    onOpenTab,
    rosterHref,
}: {
    overview: WorkspaceOverview;
    onOpenTab: (tab: WorkspaceTabId) => void;
    rosterHref: string;
}) {
    const { tiles, progress, attention, details, students } = overview;
    const studentsLabel = `${students.total} registered ${students.total === 1 ? 'student' : 'students'}`;

    return (
        <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
            <div className="space-y-5 xl:col-span-8">
                <Card
                    title="Course health"
                    subtitle="Progress of the students registered in this offering"
                >
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {tiles.map((tile) => (
                            <div key={tile.label} className="rounded-xl border border-ink-100 bg-ink-50/60 p-3.5">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                                    {tile.label}
                                </p>
                                <p className="tnum mt-1 text-lg font-semibold text-ink-900">{tile.value}</p>
                            </div>
                        ))}
                    </div>
                    <div className="mt-5 space-y-4">
                        {progress.map((row) => (
                            <ProgressRow key={row.label} row={row} />
                        ))}
                    </div>
                </Card>
                <Card title="What needs attention">
                    {attention.length === 0 ? (
                        <EmptyState
                            icon="check"
                            title="Nothing needs attention"
                            description="Draft modules, marking queues and attendance are all clear for this course."
                        />
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {attention.map((item) => (
                                <AttentionRow key={`${item.tab}-${item.title}`} item={item} onOpen={onOpenTab} />
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
            <div className="space-y-5 xl:col-span-4">
                <Card title="Offering details">
                    <dl className="space-y-3">
                        {details.map((detail) => (
                            <div key={detail.label} className="flex items-start justify-between gap-3">
                                <dt className="text-[13px] text-ink-500">{detail.label}</dt>
                                <dd className="text-right text-[13px] font-medium text-ink-800">{detail.value}</dd>
                            </div>
                        ))}
                    </dl>
                </Card>
                <Card
                    title="Enrolled students"
                    subtitle={studentsLabel}
                    actions={
                        <Action size="sm" href={rosterHref}>
                            Open full roster
                        </Action>
                    }
                >
                    {students.rows.length === 0 ? (
                        <EmptyState
                            icon="users"
                            title="No students are registered yet"
                            description="Registered students appear here with their material completion."
                        />
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {students.rows.map((row) => (
                                <StudentRow key={row.id} row={row} />
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </div>
    );
}
