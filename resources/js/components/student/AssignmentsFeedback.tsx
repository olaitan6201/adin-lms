import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import type { StudentFeedbackRow } from '@/types/student/assignments';

/** One released mark: the lecturer's own words and the figure. The register table is the only door. */
function FeedbackItem({ row }: { row: StudentFeedbackRow }) {
    return (
        <div className="rounded-xl border border-ink-100 p-3.5">
            <p className="text-[13px] font-medium text-ink-800">{row.title}</p>
            <p className="mt-1 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-600">
                {row.feedback}
            </p>
            <div className="mt-2 flex items-center gap-2">
                <Badge tone="emerald">{row.score}</Badge>
            </div>
        </div>
    );
}

/** An empty list means nothing was released to this learner, so the card is absent rather than empty. */
export function AssignmentsFeedback({ rows }: { rows: readonly StudentFeedbackRow[] }) {
    if (rows.length === 0) {
        return null;
    }

    return (
        <Section
            title="Released feedback"
            subtitle="Marks and comments the lecturer has returned to you"
        >
            <div className="space-y-3">
                {rows.map((row) => (
                    <FeedbackItem key={row.id} row={row} />
                ))}
            </div>
        </Section>
    );
}
