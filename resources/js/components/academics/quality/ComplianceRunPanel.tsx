import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { ComplianceRing } from './ComplianceRing';
import type { DeskSummary } from './deskTypes';

const tiles = [
    { key: 'coursesInScope', label: 'Courses in scope', tone: 'text-ink-900' },
    { key: 'passed', label: 'Passed', tone: 'text-brand-700' },
    { key: 'watch', label: 'Needs attention', tone: 'text-amber-700' },
    { key: 'failed', label: 'Failed', tone: 'text-rose-700' },
] as const;

export function ComplianceRunPanel({
    summary,
    busy,
    onRun,
}: {
    summary: DeskSummary;
    busy: boolean;
    onRun: () => void;
}) {
    return (
        <RegistryPanel
            subtitle={summary.scope}
            title="Compliance run"
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Badge tone="slate">{`Last run ${summary.lastRun}`}</Badge>
                    <Action
                        disabled={busy}
                        icon="refresh"
                        onClick={onRun}
                        size="sm"
                        variant="outline"
                    >
                        {busy ? 'Running checks' : 'Run checks again'}
                    </Action>
                </div>
            }
        >
            <div className="flex flex-wrap items-center gap-6">
                <ComplianceRing
                    checksRun={summary.checksRun}
                    percent={summary.percent}
                />
                <div className="grid min-w-0 flex-1 grid-cols-2 gap-4 sm:grid-cols-4">
                    {tiles.map((tile) => (
                        <div
                            className="rounded-xl border border-ink-100 p-3.5"
                            key={tile.key}
                        >
                            <p className="text-[11px] font-medium uppercase tracking-wide text-ink-400">
                                {tile.label}
                            </p>
                            <p className={`mt-1 text-2xl font-semibold tracking-[-0.02em] tnum ${tile.tone}`}>
                                {summary[tile.key]}
                            </p>
                        </div>
                    ))}
                </div>
            </div>
        </RegistryPanel>
    );
}
