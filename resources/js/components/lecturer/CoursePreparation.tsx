import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerPreparationRow } from '@/types/lecturer/courses';

/** The server supplies the presentation tone; the label is its own text, so colour is supplementary. */
function preparationRow(row: LecturerPreparationRow) {
    return (
        <li key={row.id} className="flex items-center justify-between gap-3 py-2.5">
            <span className="text-[13px] text-ink-700">{row.label}</span>
            <Badge tone={row.tone}>{row.state.label}</Badge>
        </li>
    );
}

export function CoursePreparation({ rows, overflow }: { rows: readonly LecturerPreparationRow[]; overflow: number }) {
    return (
        <Section
            title="Course preparation"
            subtitle="What must be ready before the next class"
        >
            {rows.length === 0 ? (
                <EmptyState
                    icon="layers"
                    title="No preparation items to show"
                    description="Teaching plan status and class recordings that still need publishing appear here."
                />
            ) : (
                <div>
                    <ul className="divide-y divide-ink-100">
                        {rows.map(preparationRow)}
                    </ul>
                    {overflow > 0 && (
                        <p className="mt-3 text-xs text-ink-500">and {overflow} more pending</p>
                    )}
                </div>
            )}
        </Section>
    );
}
