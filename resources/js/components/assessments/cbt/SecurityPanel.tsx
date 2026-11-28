import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import type { LogEntry } from '@/types/assessments/cbt';
import { exportSheet } from '@/lib/csv';
import { Checks } from '../Editor';

export const guards = [
    'Identity check against the registered candidate',
    'Invigilator present for the full access window',
    'Random draw of questions per attempt, options shuffled',
    'Browser restrictions where the device supports them',
    'Additional time for approved accommodations',
];

function dotTone(level: string) {
    if (level === 'warn') {
        return 'bg-amber-500';
    }

    return level === 'ok' ? 'bg-brand-500' : 'bg-ink-300';
}

export function SecurityPanel({
    selected,
    change,
    invigilationLog,
}: {
    invigilationLog: LogEntry[];
    selected: string[];
    change: (v: string[]) => void;
}) {
    return (
        <div className="grid gap-5 xl:grid-cols-2">
            <Card
                title="Invigilation log"
                subtitle="Sample records of identity checks, browser events and submissions"
                actions={
                    <Action
                        size="sm"
                        variant="ghost"
                        icon="external"
                        onClick={() =>
                            exportSheet(
                                'invigilation-log',
                                ['Time', 'Event', 'Actor', 'Level'],
                                invigilationLog.map((r) => [r.time, r.event, r.actor, r.level]),
                            )
                        }
                    >
                        Full log
                    </Action>
                }
            >
                <ol className="divide-y divide-ink-100">
                    {invigilationLog.map((r) => (
                        <li key={r.time} className="flex items-start gap-3 py-2.5">
                            <span className={`mt-0.5 size-2 shrink-0 rounded-full ${dotTone(r.level)}`} />
                            <span className="min-w-0 flex-1">
                                <span className="block text-[13px] text-ink-700">{r.event}</span>
                                <span className="mt-0.5 block text-[11px] text-ink-400">
                                    {r.time} · {r.actor}
                                </span>
                            </span>
                        </li>
                    ))}
                </ol>
            </Card>
            <Card
                title="Controls applied to a sitting"
                subtitle="Identity, invigilation, question design and browser restrictions"
            >
                <Checks labels={guards} selected={selected} change={change} />
                <p className="mt-3 text-xs text-slate-600">
                    These sample settings do not monitor a device or record new events.
                </p>
            </Card>
        </div>
    );
}
