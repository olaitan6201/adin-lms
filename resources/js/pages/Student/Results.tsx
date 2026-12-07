import { Head } from '@inertiajs/react';
import { ResultsQuery } from '@/components/student/ResultsQuery';
import { ResultsTable } from '@/components/student/ResultsTable';
import { StatTile } from '@/components/ui/data-display/StatTile';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentResultsData } from '@/types/student/results';

const UNITS_LABEL = 'Units registered';
/** The prototype's required-units tail needs a quota column that does not exist, so the hint states the scope instead. */
const UNITS_HINT = 'Across your registered courses';
/** Both sentences are the platform's own release rule: approval and publication gate every row above. */
const RELEASED_NOTE = 'Only released results appear here. A result under moderation stays hidden until it is approved and published.';

/**
 * The prototype's four-track band is kept, and only the backed figure is painted. The cap on the tile is
 * what stops one card reading as three that failed to arrive; deleting `max-w-sm` restores the four-up
 * band exactly once the other measures exist.
 */
function unitsBand(units: string) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div className="max-w-sm min-w-0">
                <StatTile
                    deltaLabel={UNITS_HINT}
                    label={UNITS_LABEL}
                    value={units}
                />
            </div>
        </div>
    );
}

/** Nothing has been released, so there is no score to question and the card is absent rather than inert. */
function queryCard(queryHref: string, released: number) {
    if (released === 0) {
        return null;
    }

    return (
        <ResultsQuery href={queryHref} />
    );
}

/**
 * The learner's results sheet. Every figure on it is a string the examination officer published, and the
 * prototype's unbacked measures and transcript control stay omitted — see `.agent-work/student-results`.
 */
export default function Results({ results }: { results: StudentResultsData }) {
    const { description, queryHref, rows, units } = results;

    return (
        <main>
            <Head title="Results" />
            <PageHeader
                description={description}
                eyebrow="Assessment"
                title="Results"
            />
            <div className="space-y-5">
                {unitsBand(units)}
                <ResultsTable rows={rows} />
                {queryCard(queryHref, rows.length)}
                <Note tone="amber">
                    {RELEASED_NOTE}
                </Note>
            </div>
        </main>
    );
}
