import { CourseDisclosure } from '@/components/learning/CourseDisclosure';
import { type Item } from '@/components/assessments/grading/AssessmentItemPanel';
import { SetupBook, type PolicyDefinition } from '@/components/assessments/grading/SetupBook';

export type ApprovedPolicy = Omit<PolicyDefinition, 'items'> & {
    id: string;
    version: number;
};
export function AmendPolicy({
    offering,
    items,
    policy,
}: {
    offering: string;
    items: Item[];
    policy: ApprovedPolicy;
}) {
    const sets = policy.sets ?? [];

    return (
        <CourseDisclosure label={`Amend grading policy · version ${policy.version}`}>
            {sets.length > 0 && (
                <section aria-label="Grade scales by admission set">
                    <p>Each learner is graded on the grade scale saved for their admission set.</p>
                    <ul className="divide-y">
                        {sets.map((set) => (
                            <li key={set.id} className="py-2">
                                <p className="font-medium">
                                    {set.label}
                                    {set.version === null ? '' : ` · scale v${set.version}`}
                                </p>
                                <ul className="mt-1 flex flex-wrap gap-x-4 gap-y-1 font-mono text-xs">
                                    {set.bands.map((band) => (
                                        <li key={band.grade}>
                                            {band.grade} · {band.minimum}%
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <SetupBook
                key={policy.id}
                url={`/courses/${offering}/assessments`}
                boundariesEditable={sets.length === 0}
                policy={{
                    ...policy,
                    items: items.map((i) => ({
                        id: i.id,
                        title: i.title,
                        kind: i.kind,
                        weight: String(i.weight_percent),
                        maximum: String(i.maximum_score),
                        rubric: i.rubric?.guide ?? '',
                        criteria: i.rubric?.criteria ?? [],
                    })),
                }}
            />
        </CourseDisclosure>
    );
}
