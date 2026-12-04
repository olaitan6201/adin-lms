import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { toast } from '@/components/ui/feedback/Toaster';
import { Card } from '@/components/ui/layout/Card';
import { gradebookKindLabels } from '@/types/assessments/gradebookDesk';
import type { LecturerGradebookPolicy } from '@/types/lecturer/gradebook';

const SUBTITLE = 'Configured by an authorised officer; the example weights are not mandated defaults. Continuous assessment is split into assignments and quizzes (20) and participation (10)';

const DIRECT_KINDS = new Set(['manual', 'attendance', 'continuous']);

const BOUNDARY_TONES: Record<string, string> = {
    A: 'emerald',
    B: 'sky',
    C: 'slate',
    D: 'amber',
    E: 'amber',
    F: 'rose',
};

function weightValue(weight: string): number {
    return Number.parseFloat(weight) || 0;
}

function marking(kind: string): string {
    return DIRECT_KINDS.has(kind) ? 'Lecturer entry' : 'Recorded from the submission or script';
}

export function WeightsPanel({ policy }: { policy: LecturerGradebookPolicy }) {
    const rubricated = policy.weights.filter((weight) => weight.criteria.length > 0);
    const total = policy.total.replace('%', '');
    const criteria = rubricated.flatMap((weight) =>
        weight.criteria.map((criterion) => ({ ...criterion, item: weight.item })),
    );

    function savePolicy() {
        toast('The grading policy is configured by an examination officer.', 'amber');
    }

    return (
        <div className="grid gap-5">
            <Card
                title="Assessment weights and grading policy"
                subtitle={SUBTITLE}
                actions={
                    <>
                        <Badge tone={total === '100' ? 'emerald' : 'rose'}>{`Total ${policy.total}`}</Badge>
                        <Action
                            icon="save"
                            variant="primary"
                            size="sm"
                            onClick={savePolicy}
                        >
                            Save policy
                        </Action>
                    </>
                }
            >
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {policy.weights.map((weight) => (
                        <div key={weight.item} className="rounded-xl border border-ink-100 p-4">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="text-[13.5px] font-semibold text-ink-800">{weight.item}</p>
                                    <p className="mt-0.5 text-xs text-ink-500">
                                        {gradebookKindLabels[weight.kind] ?? weight.kind}
                                    </p>
                                </div>
                                <span className="tnum text-xl font-semibold text-ink-900">{weight.weight}</span>
                            </div>
                            <div className="mt-3 flex items-center gap-2">
                                <input
                                    type="range"
                                    min="0"
                                    max="100"
                                    defaultValue={weightValue(weight.weight)}
                                    className="h-1.5 w-full cursor-pointer appearance-none rounded-full bg-ink-100 accent-brand-600"
                                    aria-label={`${weight.item} weight`}
                                    onChange={() => {
                                        toast('Weights are set by an examination officer.', 'amber');
                                    }}
                                />
                            </div>
                            <p className="mt-2 text-[11.5px] text-ink-400">
                                {`Maximum ${weight.maximum} · ${marking(weight.kind)}`}
                            </p>
                        </div>
                    ))}
                </div>
                <p className="mt-4 text-[11.5px] text-ink-400">
                    {`Marked under ${policy.version} · rounding ${policy.rounding}`}
                </p>
            </Card>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card title="Grade boundaries">
                    <div className="space-y-2">
                        {policy.boundaries.map((boundary) => (
                            <div key={boundary.grade} className="flex items-center justify-between gap-3 py-1.5">
                                <span className="flex items-center gap-2">
                                    <Badge tone={BOUNDARY_TONES[boundary.grade] ?? 'slate'}>{boundary.grade}</Badge>
                                    <span className="text-[13px] text-ink-600">{boundary.range}</span>
                                </span>
                                <span className="tnum text-[13px] font-medium text-ink-700">
                                    {`${boundary.points} point(s)`}
                                </span>
                            </div>
                        ))}
                    </div>
                </Card>
                <Card
                    title="Rubric"
                    subtitle="Criterion level descriptors used for subjective marking"
                    bodyClassName="p-0"
                >
                    {criteria.length === 0 ? (
                        <p className="px-5 py-4 text-[13px] text-ink-500">
                            Every item on this gradebook is marked with a single score, so no criterion-level
                            descriptors are recorded.
                        </p>
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {criteria.map((criterion) => (
                                <li
                                    key={`${criterion.item}-${criterion.title}`}
                                    className="flex items-center justify-between gap-3 px-5 py-2.5"
                                >
                                    <span className="text-[13px] text-ink-700">{criterion.title}</span>
                                    <span className="text-[12px] text-ink-400">
                                        {`${criterion.marks} marks · ${criterion.levels} levels`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </div>
    );
}
