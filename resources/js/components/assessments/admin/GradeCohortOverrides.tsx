import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';

export type GradeCohortRow = {
    id: string;
    code: string;
    label: string;
    overridden: boolean;
    version: number | null;
};

type Props = {
    cohorts: GradeCohortRow[];
    selectedCohortId: string | null;
    sessionId: string;
    editing: boolean;
    endpoint: string;
};

/** Lists the entry cohorts in a set, showing which carry their own scale instead of inheriting. */
export function GradeCohortOverrides({
    cohorts,
    selectedCohortId,
    sessionId,
    editing,
    endpoint,
}: Props) {
    function open(cohort: GradeCohortRow) {
        if (editing || cohort.id === selectedCohortId) {
            return;
        }

        router.get(
            endpoint,
            { session: sessionId, cohort: cohort.id },
            {
                preserveScroll: true,
                preserveState: false,
            },
        );
    }

    if (cohorts.length === 0) {
        return (
            <p className="text-[13px] text-ink-500">
                No entry cohorts are admitted into this set yet. Every learner in the set uses the set scale.
            </p>
        );
    }

    return (
        <div className="divide-y divide-ink-100 rounded-xl border border-ink-100">
            {cohorts.map((cohort) => (
                <div
                    className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                    key={cohort.id}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        <span className="text-[13px] font-medium text-ink-800">{cohort.code}</span>
                        <span className="truncate text-[12.5px] text-ink-500">{cohort.label}</span>
                        {cohort.overridden ? (
                            <Badge tone="amber">Own scale · v{cohort.version}</Badge>
                        ) : (
                            <Badge>Inherits set</Badge>
                        )}
                    </span>
                    <Action
                        size="sm"
                        variant={cohort.id === selectedCohortId ? 'primary' : 'ghost'}
                        disabled={editing}
                        onClick={() => {
                            open(cohort);
                        }}
                    >
                        {cohort.id === selectedCohortId ? 'Selected' : 'Configure'}
                    </Action>
                </div>
            ))}
        </div>
    );
}
