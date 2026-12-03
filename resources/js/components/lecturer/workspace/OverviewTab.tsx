import { Icon } from '@/components/icons/Icon';
import { Progress } from '@/components/registry/RecordMeasures';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Card } from '@/components/ui/layout/Card';
import type { WorkspaceOverview } from '@/types/lecturer/workspace';

const TONE_CLASSES = { amber: 'text-amber-600', rose: 'text-rose-600' } as const;

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
}

function progressRow(label: string, value: number | null, index: number) {
    if (value === null) {
        return (
            <div key={index} className="flex items-center justify-between gap-3 text-xs">
                <span className="font-medium text-ink-500">{label}</span>
                <span className="text-ink-400">Not measured yet</span>
            </div>
        );
    }

    return (
        <Progress
            key={index}
            n={value}
            label={label}
            stacked
        />
    );
}

function attentionRow(
    item: WorkspaceOverview['attention'][number],
    index: number,
    onOpen: (tab: string) => void,
) {
    return (
        <li key={index} className="flex items-start gap-3 py-3">
            <span className={`mt-0.5 ${TONE_CLASSES[item.tone]}`}>
                <Icon name={item.icon} className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-[13.5px] font-medium text-ink-800">{item.title}</span>
                <span className="mt-0.5 block text-xs text-ink-500">{item.meta}</span>
            </span>
            <Action size="sm" onClick={() => onOpen(item.tab)}>
                Open
            </Action>
        </li>
    );
}

function studentRow(row: WorkspaceOverview['students']['rows'][number]) {
    return (
        <li key={row.id} className="flex items-center gap-3 py-2.5">
            <span className="flex size-7 items-center justify-center rounded-full bg-ink-100 text-[10px] font-semibold text-ink-600">
                {initials(row.name)}
            </span>
            <span className="min-w-0 flex-1 truncate text-[13px] text-ink-700">{row.name}</span>
            <span className={`tnum text-[12px] ${row.completion !== null && row.completion < 60 ? 'text-rose-700' : 'text-ink-500'}`}>
                {row.completion === null ? '—' : `${row.completion}%`}
            </span>
        </li>
    );
}

export function OverviewTab({
    overview,
    onOpenTab,
    rosterHref,
}: {
    overview: WorkspaceOverview;
    onOpenTab: (tab: string) => void;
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
                        {progress.map((row, index) => progressRow(row.label, row.value, index))}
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
                            {attention.map((item, index) => attentionRow(item, index, onOpenTab))}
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
                            {students.rows.map((row) => studentRow(row))}
                        </ul>
                    )}
                </Card>
            </div>
        </div>
    );
}
