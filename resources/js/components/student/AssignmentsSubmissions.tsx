import { Section } from '@/components/overview/AdminOverviewSection';
import { Icon } from '@/components/icons/Icon';
import { Badge } from '@/components/ui/data-display/Badge';
import type { StudentSubmissionRow } from '@/types/student/assignments';

/** The meta line keeps only the parts the version really carries, so a typed hand-in shows its time rather than a size it never had. */
function meta(row: StudentSubmissionRow): string {
    const parts = [row.submitted, row.size, row.filename];

    return parts.filter((part): part is string => part !== null).join(' · ');
}

/**
 * One hand-in, in the prototype's shape (`student-assignments.js:82-89`): the document chip, the
 * assignment title, a single meta line and the state badge. The receipt is the app's own line under
 * the meta (`SubmissionHistory.tsx:31`) and only prints when the assignment issued one.
 */
function SubmissionItem({ row }: { row: StudentSubmissionRow }) {
    const receipt = row.receipt;

    return (
        <li className="flex items-start gap-3 py-3">
            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                <Icon name="document" className="h-4 w-4" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium text-ink-800">{row.title}</span>
                <span className="mt-0.5 block text-xs text-ink-500">{meta(row)}</span>
                {receipt !== null && (
                    <span className="mt-1 block text-xs text-ink-500">
                        Receipt: <code>{receipt}</code>
                    </span>
                )}
            </span>
            <Badge tone={row.tone}>{row.state}</Badge>
        </li>
    );
}

/** Work this learner handed in. Nothing handed in means no card, never a panel of nothing. */
export function AssignmentsSubmissions({ rows }: { rows: readonly StudentSubmissionRow[] }) {
    if (rows.length === 0) {
        return null;
    }

    return (
        <Section
            title="Submitted work"
            subtitle="Your uploads and their receipts"
        >
            <ul className="divide-y divide-ink-100">
                {rows.map((row) => (
                    <SubmissionItem
                        key={row.id}
                        row={row}
                    />
                ))}
            </ul>
        </Section>
    );
}
