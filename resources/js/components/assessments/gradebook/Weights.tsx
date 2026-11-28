import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import type { GradePolicy } from '@/types/assessments/gradebook';

const gradeTones = ['emerald', 'sky', 'slate', 'amber', 'amber', 'rose'];

export function Weights({
    saved,
    save,
    policy: { gradeWeights, boundaries, rubric },
}: {
    policy: GradePolicy;
    saved: number[];
    save: (values: number[]) => void;
}) {
    const [weights, setWeights] = useState(saved);
    const [message, setMessage] = useState('');
    const total = weights.reduce((sum, value) => sum + value, 0);

    function savePolicy() {
        if (total !== 100) {
            setMessage('Weights must add up to 100%.');
            return;
        }

        save(weights);
        setMessage('Policy saved locally.');
    }

    function adjustWeight(index: number, value: number) {
        setWeights((previous) => previous.map((weight, position) => (position === index ? value : weight)));
        setMessage('');
    }

    return (
        <Card
            title="Assessment weights and grade boundaries"
            subtitle="Continuous assessment is split into assignments and quizzes (20) and participation (10)."
            actions={
                <>
                    <Badge tone={total === 100 ? 'emerald' : 'rose'}>Total {total}%</Badge>
                    <Action
                        size="sm"
                        icon="save"
                        variant="primary"
                        onClick={savePolicy}
                    >
                        Save policy
                    </Action>
                </>
            }
        >
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {gradeWeights.map((weight, index) => (
                    <div key={weight.item} className="rounded-xl border border-ink-100 p-4">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <p className="text-[13.5px] font-semibold text-ink-800">{weight.item}</p>
                                <p className="mt-0.5 text-xs text-ink-500">{weight.source}</p>
                            </div>
                            <span className="text-xl font-semibold text-ink-900 tnum">{weights[index]}%</span>
                        </div>
                        <input
                            aria-label={`${weight.item} weight`}
                            type="range"
                            className="mt-3 h-1.5 w-full cursor-pointer appearance-none rounded-full bg-ink-100 accent-brand-600"
                            min="0"
                            max="100"
                            value={weights[index]}
                            onChange={(event) => adjustWeight(index, event.target.valueAsNumber)}
                        />
                        <p className="mt-2 text-[11.5px] text-ink-400">{weight.policy}</p>
                    </div>
                ))}
            </div>
            <p role="status">{message}</p>
            <div className="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card
                    title="Boundaries for score edits"
                    subtitle="These sample boundaries calculate the grade when a score changes. The original grading policy is not specified for the sample records."
                >
                    <dl className="space-y-2">
                        {boundaries.map(([grade, low], index) => (
                            <div key={grade} className="flex items-center justify-between gap-3 py-1.5">
                                <dt>
                                    <Badge tone={gradeTones[index]}>{grade}</Badge>
                                </dt>
                                <dd className="flex items-baseline gap-2 text-[13px] text-ink-600">
                                    <span>
                                        {low} – {index ? boundaries[index - 1][1] - 1 : 100}
                                    </span>
                                    <span className="font-medium text-ink-700 tnum">{5 - index} point(s)</span>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </Card>
                <Card title="Rubric" subtitle="Criterion level descriptors used for subjective marking">
                    <ul className="divide-y divide-ink-100">
                        {rubric.map(([criterion, descriptor]) => (
                            <li key={criterion} className="flex items-center justify-between gap-3 py-2.5">
                                <span className="text-[13px] text-ink-700">{criterion}</span>
                                <span className="text-[12px] text-ink-400">{descriptor}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </Card>
    );
}