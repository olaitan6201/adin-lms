import { Section } from '@/components/overview/AdminOverviewSection';
import type { StudentAssignmentRules } from '@/types/student/assignments';

/** The prototype's five rule rows, in its own order, bound to the one assignment the server named. */
function ruleRows(rules: StudentAssignmentRules) {
    return [
        { label: 'Accepted formats', value: rules.formats },
        { label: 'Maximum file size', value: rules.maxSize },
        { label: 'Late submissions', value: rules.late },
        { label: 'Revision', value: rules.revision },
        { label: 'Individual or group', value: rules.individualOrGroup },
    ];
}

/**
 * Rules belong to a single assignment, so the card speaks only when the read model picked one.
 * `null` means nothing in this register is open, and the screen states no rule it cannot name.
 */
export function AssignmentsRules({ rules }: { rules: StudentAssignmentRules | null }) {
    if (rules === null) {
        return null;
    }

    return (
        <Section
            title="Submission rules"
            subtitle={`Applied to ${rules.title}`}
        >
            <ul className="divide-y divide-ink-100">
                {ruleRows(rules).map((rule) => (
                    <li key={rule.label} className="flex items-center justify-between gap-3 py-2.5">
                        <span className="text-[13px] text-ink-600">{rule.label}</span>
                        <span className="text-[13px] font-medium text-ink-800">{rule.value}</span>
                    </li>
                ))}
            </ul>
        </Section>
    );
}
