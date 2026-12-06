import { GradeBandList } from '@/components/assessments/grading/GradeBandList';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { GradebookWeightCard } from '@/components/lecturer/gradebook/GradebookWeightCard';
import type { LecturerGradebookComponent, LecturerGradebookPolicy } from '@/types/lecturer/gradebook';

const SUBTITLE =
    'The components assessed in this course and the percentage each contributes, read from the approved policy version. The A–F scale is set by an authorised officer.';

function rounding(rule: string): string {
    return rule.replaceAll('_', ' ');
}

function criteria(components: LecturerGradebookComponent[]) {
    return components.flatMap((component) =>
        component.criteria.map((criterion) => ({ ...criterion, component: component.title })),
    );
}

export function WeightsPanel({ policy }: { policy: LecturerGradebookPolicy }) {
    const recorded = criteria(policy.components);

    return (
        <div className="grid gap-5">
            <Card
                title="Assessment weights and grading policy"
                subtitle={SUBTITLE}
                actions={
                    <Badge tone={policy.total.replace('%', '') === '100' ? 'emerald' : 'rose'}>
                        {`Total ${policy.total}`}
                    </Badge>
                }
            >
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {policy.components.map((component) => (
                        <GradebookWeightCard
                            key={component.key}
                            component={component}
                        />
                    ))}
                </div>
                <p className="mt-4 text-[11.5px] text-ink-400">
                    {`Marked under ${policy.version} · rounding ${rounding(policy.rounding)} · the component percentages are locked for this course`}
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
                    {recorded.length === 0 ? (
                        <p className="px-5 py-4 text-[13px] text-ink-500">
                            Every item on this gradebook is marked with a single score, so no criterion-level
                            descriptors are recorded.
                        </p>
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {recorded.map((criterion) => (
                                <li
                                    key={`${criterion.component}-${criterion.title}`}
                                    className="flex items-center justify-between gap-3 px-5 py-2.5"
                                >
                                    <span className="text-[13px] text-ink-700">
                                        {`${criterion.component} · ${criterion.title}`}
                                    </span>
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
