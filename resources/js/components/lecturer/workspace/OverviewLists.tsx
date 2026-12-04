import { Icon } from '@/components/icons/Icon';
import { Progress } from '@/components/registry/RecordMeasures';
import { Action } from '@/components/ui/controls/Action';
import type { WorkspaceAttention, WorkspaceOverview, WorkspaceTabId } from '@/types/lecturer/workspace';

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

export function ProgressRow({ row }: { row: WorkspaceOverview['progress'][number] }) {
    if (row.value === null) {
        return (
            <div className="flex items-center justify-between gap-3 text-xs">
                <span className="font-medium text-ink-500">{row.label}</span>
                <span className="text-ink-400">Not measured yet</span>
            </div>
        );
    }

    return (
        <Progress
            n={row.value}
            label={row.label}
            stacked
        />
    );
}

export function AttentionRow({
    item,
    onOpen,
}: {
    item: WorkspaceAttention;
    onOpen: (tab: WorkspaceTabId) => void;
}) {
    return (
        <li className="flex items-start gap-3 py-3">
            <span className={`mt-0.5 ${TONE_CLASSES[item.tone]}`}>
                <Icon name={item.icon} className="size-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-[13.5px] font-medium text-ink-800">{item.title}</span>
                <span className="mt-0.5 block text-xs text-ink-500">{item.meta}</span>
            </span>
            {'href' in item ? (
                <Action size="sm" href={item.href}>
                    Open
                </Action>
            ) : (
                <Action size="sm" onClick={() => onOpen(item.tab)}>
                    Open
                </Action>
            )}
        </li>
    );
}

export function StudentRow({ row }: { row: WorkspaceOverview['students']['rows'][number] }) {
    return (
        <li className="flex items-center gap-3 py-2.5">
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
