import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { CourseDisclosure } from '@/components/learning/CourseDisclosure';
import { SetupBook } from '@/components/assessments/grading/SetupBook';
import { gradebookKindLabels } from '@/types/assessments/gradebookDesk';
import type { GradebookPolicy as Policy, GradebookWeight } from '@/types/assessments/gradebookDesk';
import { editorPolicy } from './policyEditor';

type Props = {
    policy: Policy;
    activate: string | null;
};

export function GradebookPolicy({ policy, activate }: Props) {
    const rubricated = policy.weights.filter((weight) => weight.criteria.length > 0);

    function criteria(weight: GradebookWeight): string {
        if (weight.reserved === true) {
            return 'Held until a record is set';
        }

        return weight.criteria.length === 0 ? 'Single score' : `${weight.criteria.length} criteria`;
    }

    return (
        <div className="grid gap-5">
            {activate !== null && (
                <CourseDisclosure label={`Amend grading policy · ${policy.version}`}>
                    <SetupBook
                        key={policy.configuration.id}
                        url={activate}
                        policy={editorPolicy(policy)}
                        boundariesEditable={policy.sets.length === 0}
                    />
                </CourseDisclosure>
            )}
            <Card
                title="Assessment weights and grading policy"
                subtitle={`${policy.version} · rounding ${policy.rounding} · weights total ${policy.total}`}
                bodyClassName="p-0"
            >
                <Table
                    columns={['Item', 'Type', 'Weight', 'Maximum', 'Criteria']}
                    rowKeys={policy.weights.map((weight) => weight.item)}
                    scrollLabel="Assessment weights"
                    empty="This gradebook has no assessment items yet."
                    rows={policy.weights.map((weight) => [
                        <span key="item" className="text-[13px] font-medium text-ink-900">
                            {weight.item}
                        </span>,
                        <span key="kind" className="text-[13px] text-ink-500">
                            {gradebookKindLabels[weight.kind] ?? weight.kind}
                        </span>,
                        <span key="weight" className="tnum text-[13px]">
                            {weight.weight}
                        </span>,
                        <span key="maximum" className="tnum text-[13px]">
                            {weight.maximum}
                        </span>,
                        <span key="criteria" className="text-[13px] text-ink-500">
                            {criteria(weight)}
                        </span>,
                    ])}
                />
            </Card>
            <div className="grid gap-5 lg:grid-cols-2">
                <Card title="Grade boundaries" bodyClassName="p-0">
                    {policy.sets.length > 0 ? (
                        <ul className="divide-y divide-ink-100">
                            {policy.sets.map((set) => (
                                <li key={set.id} className="px-5 py-4">
                                    <p className="text-[13px] font-semibold text-ink-900">
                                        {set.label}
                                        {set.version !== null && (
                                            <span className="ml-2 text-[11.5px] font-normal text-ink-400">
                                                Scale v{set.version}
                                            </span>
                                        )}
                                    </p>
                                    <ul className="mt-2 space-y-1.5">
                                        {set.bands.map((band) => (
                                            <li key={`${set.id}-${band.grade}`} className="flex items-center gap-3">
                                                <Badge tone="sky">{band.grade}</Badge>
                                                <span className="text-[13px] text-ink-600">{band.range}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {policy.boundaries.map((boundary) => (
                                <li key={boundary.grade} className="flex items-center gap-3 px-5 py-3">
                                    <Badge tone="sky">{boundary.grade}</Badge>
                                    <span className="text-[13px] text-ink-600">
                                        from {boundary.minimum} upwards
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <div className="px-5 py-4">
                        <Note>
                            {policy.sets.length > 0
                                ? 'Each learner is graded on the scale saved for their admission set, so everyone admitted together reads the same bands.'
                                : 'Boundaries belong to the policy version shown above, so a released result can always be read against the scale that produced it.'}
                        </Note>
                    </div>
                </Card>
                <Card
                    title="Rubric"
                    subtitle="Criterion level descriptors used for subjective marking"
                    bodyClassName="p-0"
                >
                    {rubricated.length === 0 ? (
                        <p className="px-5 py-4 text-[13px] text-ink-500">
                            Every item on this gradebook is marked with a single score, so no criterion-level
                            feedback is recorded.
                        </p>
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {rubricated.map((weight) => (
                                <li key={weight.item} className="px-5 py-4">
                                    <p className="text-[13px] font-semibold text-ink-900">{weight.item}</p>
                                    <ul className="mt-2 space-y-1.5">
                                        {weight.criteria.map((criterion) => (
                                            <li
                                                key={`${weight.item}-${criterion.title}`}
                                                className="flex flex-wrap items-center gap-2 text-[13px] text-ink-600"
                                            >
                                                <span className="min-w-0 flex-1">{criterion.title}</span>
                                                <Badge tone="slate">{criterion.marks} marks</Badge>
                                                <span className="text-xs text-ink-400">
                                                    {criterion.levels} level{criterion.levels === '1' ? '' : 's'}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </div>
    );
}
