import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import type { StudentClaimRow, StudentClaimState } from '@/types/student/downloads';

/**
 * The tone follows the word, so colour never carries the state on its own (WCAG SC 1.4.1) and a
 * caller cannot pair a confident colour with an unproven claim.
 */
const stateTones: Record<StudentClaimState, string> = {
    Available: 'emerald',
    'Where available': 'amber',
    'Device dependent': 'amber',
    Target: 'amber',
};

/** A claim is read, not clicked: the row is text plus a state word, never a link or a checkbox. */
function ClaimRow({ row }: { row: StudentClaimRow }) {
    return (
        <li className="flex items-center justify-between gap-3 py-2.5">
            <span className="min-w-0 flex-1 text-[13px] text-ink-700">{row.label}</span>
            <Badge tone={stateTones[row.state]}>
                {row.state}
            </Badge>
        </li>
    );
}

/**
 * One card of product claims. The sentences wrap rather than truncate, because they are the
 * promise the learner has to be able to read in full.
 */
export function DownloadsCapabilityCard({ title, subtitle, rows }: {
    title: string;
    subtitle: string;
    rows: readonly StudentClaimRow[];
}) {
    return (
        <Section
            title={title}
            subtitle={subtitle}
        >
            <ul className="divide-y divide-ink-100">
                {rows.map((row) => (
                    <ClaimRow
                        key={row.label}
                        row={row}
                    />
                ))}
            </ul>
        </Section>
    );
}
