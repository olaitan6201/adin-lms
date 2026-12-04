import type {
    RegisterMark,
    RegisterStatus,
    RosterLearner,
} from '@/types/assessments/attendance';

const statuses = ['present', 'late', 'absent', 'excused'] as const;

type RowStatus = (typeof statuses)[number];

const selectedTone: Record<RegisterStatus, string> = {
    present: 'bg-brand-600 text-white',
    absent: 'bg-rose-600 text-white',
    excused: 'bg-ink-700 text-white',
};

const lateTitle = 'Late is not recorded by this attendance source.';

function toneFor(status: RowStatus, selected: boolean): string {
    if (status === 'late') {
        return 'cursor-not-allowed bg-ink-50 text-ink-300';
    }

    return selected ? selectedTone[status] : 'bg-white text-ink-500 hover:bg-ink-50';
}

interface MarkRowProps {
    learner: RosterLearner;
    value: RegisterMark;
    correction: boolean;
    reason: string;
    error?: string;
    change: (learner: string, status: RegisterStatus) => void;
    explain: (learner: string, reason: string) => void;
}

export function MarkRow({ learner, value, correction, reason, error, change, explain }: MarkRowProps) {
    return (
        <div className="py-2">
            <div
                role="group"
                aria-label={learner.name}
                className="flex items-center gap-3"
            >
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-[13px] text-ink-700">{learner.name}</span>
                    <span className="block truncate text-[11px] text-ink-500">{learner.matric}</span>
                </span>
                <div className="flex items-center gap-1">
                    {statuses.map((status) => {
                        const selected = value === status;
                        const disabled = status === 'late';

                        return (
                            <button
                                key={status}
                                type="button"
                                disabled={disabled}
                                title={disabled ? lateTitle : undefined}
                                aria-pressed={selected}
                                className={`rounded-md px-2 py-1 text-[11px] font-semibold capitalize transition-colors focus-visible:ring-2 focus-visible:ring-brand-500 ${toneFor(status, selected)}`}
                                onClick={() => {
                                    if (status !== 'late') {
                                        change(learner.value, status);
                                    }
                                }}
                            >
                                {status}
                            </button>
                        );
                    })}
                </div>
            </div>
            {correction && (
                <label className="mt-2 block">
                    <span className="text-[11px] font-semibold text-amber-800">
                        Reason for correcting {learner.name.split(' ')[0]}&rsquo;s mark
                    </span>
                    <input
                        className="mt-1 w-full rounded-lg border border-amber-300 bg-amber-50/60 px-2.5 py-1.5 text-[13px]"
                        aria-label={`Reason for correcting ${learner.name}`}
                        value={reason}
                        onChange={(event) => explain(learner.value, event.target.value)}
                    />
                </label>
            )}
            {error && <p className="mt-1 text-[12px] text-rose-700">{error}</p>}
        </div>
    );
}
