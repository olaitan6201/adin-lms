import { GradeBandList } from '@/components/assessments/grading/GradeBandList';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { gradebookKindLabels } from '@/types/assessments/gradebookDesk';
import type { LecturerGradebookPolicy, LecturerGradebookWeight } from '@/types/lecturer/gradebook';

const SUBTITLE = 'Weights, boundaries and rubric are read from the approved policy version.';

const DIRECT_KINDS = new Set(['manual', 'attendance', 'continuous']);

function weightValue(weight: string): number {
    return Number.parseFloat(weight) || 0;
}

function rounding(rule: string): string {
    return rule.replaceAll('_', ' ');
}

function marking(kind: string): string {
    return DIRECT_KINDS.has(kind) ? 'Lecturer entry' : 'Recorded from the submission or script';
}

function summary(weight: LecturerGradebookWeight): string {
    if (weight.reserved === true) {
        return 'Held until the course has its first record for this component';
    }

    const members = weight.members && weight.members > 1 ? `${weight.members} items · ` : '';

    return `Maximum ${weight.maximum} · ${members}${marking(weight.kind)}`;
}

export function WeightsPanel({ policy }: { policy: LecturerGradebookPolicy }) {
    const rubricated = policy.weights.filter((weight) => weight.criteria.length > 0);
    const total = policy.total.replace('%', '');
    const criteria = rubricated.flatMap((weight) =>
        weight.criteria.map((criterion) => ({ ...criterion, item: weight.item })),
    );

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
                            disabled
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
                                    disabled
                                />
                            </div>
                            <p className="mt-2 text-[11.5px] text-ink-400">{summary(weight)}</p>
                        </div>
                    ))}
                </div>
                <p className="mt-4 text-[11.5px] text-ink-400">
                    {`Marked under ${policy.version} · rounding ${rounding(policy.rounding)}`}
                </p>
            </Card>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card title="Grade boundaries">
                    {policy.sets.length > 0 ? (
                        <div className="space-y-4">
                            {policy.sets.map((set) => (
                                <div key={set.id}>
                                    <p className="mb-2 text-[13px] font-semibold text-ink-900">
                                        {set.label}
                                        {set.version === null && (
                                            <span className="ml-2 text-[11.5px] font-normal text-rose-700">
                                                No scale saved
                                            </span>
                                        )}
                                    </p>
                                    <GradeBandList bands={set.bands} />
                                </div>
                            ))}
                        </div>
                    ) : (
                        <GradeBandList bands={policy.boundaries} />
                    )}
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
