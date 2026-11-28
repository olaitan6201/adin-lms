import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';

export function ScriptRubric({
    rubric,
    maximum,
    values,
    score,
    start,
    change,
}: {
    rubric: string[];
    maximum: number[];
    values?: string[];
    score: number | null;
    start: () => void;
    change: (index: number, value: string) => void;
}) {
    const total = values?.every((value) => value !== '')
        ? values.reduce((sum, value) => sum + Number(value), 0)
        : undefined;
    const possible = maximum.reduce((sum, limit) => sum + limit, 0);

    return (
        <Card title="Rubric" subtitle="Weighted criteria applied to this submission">
            {!values ? (
                <>
                    <p>No criterion marks recorded. {score !== null && `Recorded score: ${score} / 100.`}</p>
                    <Action onClick={start}>Enter criterion marks</Action>
                </>
            ) : (
                <>
                    <div className="divide-y divide-ink-100">
                        {rubric.map((criterion, index) => (
                            <label
                                key={criterion}
                                className="flex items-center justify-between gap-3 py-2.5"
                            >
                                <span className="text-[13px] text-ink-700">
                                    {criterion}
                                </span>
                                <span className="flex items-center gap-3">
                                    <input
                                        type="number"
                                        min={0}
                                        max={maximum[index]}
                                        step={1}
                                        value={values[index]}
                                        aria-label={criterion}
                                        className="tnum w-16 rounded-lg border border-ink-200 px-2 py-1 text-[13px] text-ink-800"
                                        onChange={(event) => change(index, event.target.value)}
                                    />
                                    <span className="tnum text-[13px] text-ink-500">
                                        / {maximum[index]}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    <p className="mt-3 flex items-center justify-between border-t border-ink-100 pt-3">
                        <span className="text-[13px] font-semibold text-ink-800">
                            Total
                        </span>
                        <span className="tnum text-[15px] font-semibold text-ink-900">
                            {total ?? '—'} / {possible}
                        </span>
                    </p>
                </>
            )}
        </Card>
    );
}
