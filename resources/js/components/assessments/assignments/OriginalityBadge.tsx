import { Badge } from '@/components/ui/data-display/Badge';
import type { OriginalitySummary } from '@/types/assessments/originality';

/**
 * The similarity standing of one hand-in, as the marking queue shows it.
 *
 * Both the words and the colour come from the server, and the score is only printed when the report says the
 * row carries a figure a marker can act on: a script that has not run, could not run or failed has no number
 * worth reading, and what a score means is the report panel's business rather than this badge's.
 */
export function OriginalityBadge({ summary }: { summary: OriginalitySummary | null }) {
    if (summary === null) {
        return (
            <span className="text-[12.5px] text-ink-400">No check recorded</span>
        );
    }

    return (
        <Badge tone={summary.tone}>
            {standing(summary)}
        </Badge>
    );
}

function standing(summary: OriginalitySummary): string {
    if (!summary.checked || summary.score === null) {
        return summary.stateLabel;
    }

    return `${summary.stateLabel} · ${summary.score}%`;
}
