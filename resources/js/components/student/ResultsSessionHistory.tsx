import { Section } from '@/components/overview/AdminOverviewSection';
import type { StudentSessionRow } from '@/types/student/results';

const TITLE = 'Session history';
const SUBTITLE = 'Scores from previous sessions';
/** The list holds only sessions with released scores, so an absent session is stated rather than padded. */
const EMPTY_HISTORY = 'There are no earlier released sessions yet.';

function historyRow(entry: StudentSessionRow) {
    return (
        <li
            key={entry.session}
            className="flex items-center justify-between gap-3 py-3"
        >
            <div>
                <p className="text-[13px] font-medium text-ink-800">{entry.session}</p>
                <p className="mt-0.5 text-xs text-ink-500">{`${entry.courses} · ${entry.units}`}</p>
            </div>
            <span className="text-[15px] font-semibold text-ink-900 tnum">{entry.gpa}</span>
        </li>
    );
}

function historyBody(entries: readonly StudentSessionRow[]) {
    if (entries.length === 0) {
        return (
            <p className="text-[13px] leading-relaxed text-ink-500">{EMPTY_HISTORY}</p>
        );
    }

    return (
        <ul className="divide-y divide-ink-100">
            {entries.map(historyRow)}
        </ul>
    );
}

/**
 * Earlier sessions, newest first, exactly as the calendar released them. The grade point average is the
 * server's own credit-weighted figure; nothing here averages the visible rows.
 */
export function ResultsSessionHistory({ entries }: { entries: readonly StudentSessionRow[] }) {
    return (
        <Section
            subtitle={SUBTITLE}
            title={TITLE}
        >
            {historyBody(entries)}
        </Section>
    );
}
