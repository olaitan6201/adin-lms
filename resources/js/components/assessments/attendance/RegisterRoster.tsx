import {
    registerStatuses,
    type RegisterMark,
    type RegisterStatus,
    type RosterLearner,
} from '@/types/assessments/attendance';
import { needsReason, type Marks, type Reasons } from './registerMarks';

const selectedTone: Record<RegisterStatus, string> = {
    present: 'bg-brand-600 text-white',
    absent: 'bg-rose-600 text-white',
    excused: 'bg-ink-700 text-white',
};

function LearnerRow({
    learner,
    value,
    correction,
    reason,
    error,
    change,
    explain,
}: {
    learner: RosterLearner;
    value: RegisterMark;
    correction: boolean;
    reason: string;
    error?: string;
    change: (learner: string, status: RegisterStatus) => void;
    explain: (learner: string, reason: string) => void;
}) {
    return (
        <div className="py-2">
            <div
                role="radiogroup"
                aria-label={learner.name}
                className="flex items-center gap-3"
            >
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-[13px] text-ink-700">{learner.name}</span>
                    <span className="block truncate text-[11px] text-ink-500">{learner.matric}</span>
                </span>
                <div className="flex items-center gap-1">
                    {registerStatuses.map((status) => {
                        const checked = value === status;
                        const tone = checked
                            ? selectedTone[status]
                            : 'bg-white text-ink-500 hover:bg-ink-50';

                        return (
                            <label
                                key={status}
                                className={`cursor-pointer rounded-md px-2 py-1 text-[11px] font-semibold capitalize transition-colors focus-within:ring-2 focus-within:ring-brand-500 ${tone}`}
                            >
                                <input
                                    type="radio"
                                    className="sr-only"
                                    name={learner.value}
                                    checked={checked}
                                    onChange={() => change(learner.value, status)}
                                />
                                {status}
                            </label>
                        );
                    })}
                </div>
            </div>
            {correction && (
                <label className="mt-2 block">
                    <span className="text-[11px] font-semibold text-amber-800">
                        Reason for correcting {learner.name.split(' ')[0]}'s mark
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

interface RegisterRosterProps {
    roster: RosterLearner[];
    initial: Marks;
    marks: Marks;
    reasons: Reasons;
    errors: Record<string, string>;
    change: (learner: string, status: RegisterStatus) => void;
    explain: (learner: string, reason: string) => void;
}

export function RegisterRoster({
    roster,
    initial,
    marks,
    reasons,
    errors,
    change,
    explain,
}: RegisterRosterProps) {
    return (
        <div className="divide-y divide-ink-100">
            {roster.map((learner) => (
                <LearnerRow
                    key={learner.value}
                    learner={learner}
                    value={marks[learner.value]}
                    correction={needsReason(initial, marks, learner.value)}
                    reason={reasons[learner.value] ?? ''}
                    error={errors[`marks.${learner.value}.reason`]}
                    change={change}
                    explain={explain}
                />
            ))}
        </div>
    );
}
