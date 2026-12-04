import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { DeskSubmission, RubricCriterion } from '@/types/assessments/assignments';

interface RubricMarkingProps {
    row: DeskSubmission;
    levels: Record<string, string>;
    points: string;
    choose: (criterion: string, level: string) => void;
    setPoints: (points: string) => void;
}

function maximumOf(criterion: RubricCriterion): number {
    return criterion.levels.reduce((maximum, level) => Math.max(maximum, level.points), 0);
}

function Bar({ value, maximum }: { value: number; maximum: number }) {
    const width = maximum > 0 ? Math.min(100, (value / maximum) * 100) : 0;

    return (
        <span className="h-1.5 w-24 overflow-hidden rounded-full bg-ink-100">
            <span
                className="block h-full rounded-full bg-brand-500"
                style={{ width: `${width}%` }}
            />
        </span>
    );
}

function Total({ awarded, maximum }: { awarded: number; maximum: number }) {
    return (
        <div className="mt-3 flex items-center justify-between border-t border-ink-100 pt-3">
            <span className="text-[13px] font-semibold text-ink-800">Total</span>
            <span className="tnum text-[15px] font-semibold text-ink-900">
                {awarded} / {maximum}
            </span>
        </div>
    );
}

export function RubricMarking({ row, levels, points, choose, setPoints }: RubricMarkingProps) {
    const rubric = row.rubric ?? [];

    if (rubric.length === 0) {
        const awarded = Number(points) || 0;

        return (
            <>
                <div className="py-2.5">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-[13px] text-ink-700">Points</span>
                        <span className="flex items-center gap-3">
                            <span className="tnum text-[13px] text-ink-500">
                                {awarded} / {row.maximum}
                            </span>
                            <Bar value={awarded} maximum={row.maximum} />
                        </span>
                    </div>
                    <Input
                        className="mt-2"
                        inputMode="decimal"
                        aria-label="Points awarded"
                        value={points}
                        onChange={(event) => setPoints(event.target.value)}
                    />
                </div>
                <Total awarded={awarded} maximum={row.maximum} />
            </>
        );
    }

    const awarded = rubric.reduce((sum, criterion) => {
        const chosen = criterion.levels.find((level) => level.id === levels[criterion.id]);

        return sum + (chosen?.points ?? 0);
    }, 0);

    return (
        <>
            <div className="divide-y divide-ink-100">
                {rubric.map((criterion) => {
                    const maximum = maximumOf(criterion);
                    const chosen = criterion.levels.find((level) => level.id === levels[criterion.id]);
                    const earned = chosen?.points ?? 0;

                    return (
                        <div key={criterion.id} className="grid gap-2 py-2.5">
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-[13px] text-ink-700">{criterion.title}</span>
                                <span className="flex items-center gap-3">
                                    <span className="tnum text-[13px] text-ink-500">
                                        {earned} / {maximum}
                                    </span>
                                    <Bar value={earned} maximum={maximum} />
                                </span>
                            </div>
                            <NativeSelect
                                className="w-full"
                                aria-label={`${criterion.title} level`}
                                value={levels[criterion.id] ?? ''}
                                onChange={(event) => choose(criterion.id, event.target.value)}
                            >
                                <option value="">Choose a level</option>
                                {criterion.levels.map((level) => (
                                    <option key={level.id} value={level.id}>
                                        {level.label} · {level.points}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    );
                })}
            </div>
            <Total awarded={awarded} maximum={row.maximum} />
        </>
    );
}
