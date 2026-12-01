import { Records, cap, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import type { CourseModule, CourseOutcome, CoursePolicy } from '@/types/registry/course';

type CoursePlanProps = {
    outcomes: CourseOutcome[];
    structure: CourseModule[];
    policy: CoursePolicy | null;
    mapping: string | null;
};

export function CoursePlan({ outcomes, structure, policy, mapping }: CoursePlanProps) {
    return (
        <>
            <Records
                title="Learning outcomes and programme mapping"
                subtitle="CCMAS mapping checked at approval and re-checked by quality assurance"
                actions={
                    mapping ? (
                        <Action
                            size="sm"
                            variant="primary"
                            icon="target"
                            href={mapping}
                        >
                            Edit outcomes in academic core
                        </Action>
                    ) : (
                        status(`${outcomes.length} recorded`)
                    )
                }
                columns={['Ref', 'Course learning outcome', 'Programme outcomes']}
                rowKeys={outcomes.map((outcome) => outcome.id)}
                rows={outcomes.map((outcome, index) => [
                    <span key="ref" className="font-mono text-[11.5px] text-ink-500">
                        {`LO${index + 1}`}
                    </span>,
                    <span key="outcome" className="text-[13px] text-ink-700">
                        {outcome.statement}
                    </span>,
                    <span key="mapped" className="text-[12.5px] text-brand-700">
                        {outcome.mapped.length === 0 ? 'Unmapped' : outcome.mapped.join(' / ')}
                    </span>,
                ])}
            />
            <Records
                title="Course structure"
                subtitle="The lesson sequence carried by the offerings of this course, drafts included"
                columns={['Offering', 'Sequence', 'Topic', 'Kind', 'Materials', 'State']}
                rowKeys={structure.map((module) => module.id)}
                rows={structure.map((module) => [
                    <span key="offering" className="font-mono text-[12px] text-ink-500">
                        {module.offering}
                    </span>,
                    <span key="position" className="tnum text-[12.5px] font-medium text-ink-700">
                        {module.position}
                    </span>,
                    <span key="module" className="text-[13px] text-ink-800">
                        {module.title}
                    </span>,
                    <span key="kind" className="text-[12.5px] text-ink-500">
                        {module.kind === '' ? '—' : cap(module.kind.replaceAll('-', ' '))}
                    </span>,
                    <span key="materials" className="tnum text-[12.5px] text-ink-500">
                        {module.materials}
                    </span>,
                    status(cap(module.state), module.state === 'draft' ? 'amber' : 'emerald'),
                ])}
            />
            {policy === null ? (
                <Note amber>
                    No grading policy is attached to an offering of this course, so there is no assessment plan to
                    show. Policies are recorded by the marker on the course assessment desk.
                </Note>
            ) : (
                <Records
                    title="Assessment plan"
                    subtitle={`Weighted components of ${policy.name} ${policy.version} (${policy.rounding}) for ${policy.offering}`}
                    actions={status(`Total ${policy.total}`)}
                    columns={['Component', 'Source', 'Weight', 'Kind', 'Ceiling']}
                    rowKeys={policy.items.map((item) => item.id)}
                    rows={policy.items.map((item) => [
                        <span key="component" className="text-[13px] font-medium text-ink-800">
                            {item.component}
                        </span>,
                        <span key="source" className="text-[13px] text-ink-600">
                            {item.source ?? 'No linked assessment item'}
                        </span>,
                        <span key="weight" className="tnum text-[13px] font-semibold text-ink-900">
                            {item.weight}
                        </span>,
                        <span key="kind" className="text-[12.5px] text-ink-500">
                            {item.kind === null ? '—' : cap(item.kind.replaceAll('_', ' '))}
                        </span>,
                        <span key="maximum" className="tnum text-[12.5px] text-ink-500">
                            {item.maximum}
                        </span>,
                    ])}
                />
            )}
        </>
    );
}
