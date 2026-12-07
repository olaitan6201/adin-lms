import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { ResultsPolicyCard } from '@/components/student/ResultsPolicyCard';
import { ResultsSessionHistory } from '@/components/student/ResultsSessionHistory';
import { ResultsSheetLink } from '@/components/student/ResultsSheetLink';
import { ResultsStandingBand } from '@/components/student/ResultsStandingBand';
import { ResultsTable } from '@/components/student/ResultsTable';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentResultsData } from '@/types/student/results';

/** Both sentences are the platform's own release rule: approval and publication gate every row above. */
const RELEASED_NOTE = 'Only released results appear here. A result under moderation stays hidden until it is approved and published.';

/** Nothing published means nothing to export, so the header carries no control rather than a dead one. */
function sheetAction(sheet: string | null): ReactNode {
    if (sheet === null) {
        return undefined;
    }

    return <ResultsSheetLink href={sheet} />;
}

/**
 * The learner's standing result sheet: the four measures of the session, every released course, the
 * sessions behind it and the policy that produced the numbers. Every figure on it is a string the
 * examination officer published, so an unmeasured value arrives as the server's own `—`.
 */
export default function Results({ results }: { results: StudentResultsData }) {
    const { description, history, pending, policy, queryHref, released, rows, sheet, tiles } = results;

    return (
        <main>
            <Head title="Results" />
            <PageHeader
                actions={sheetAction(sheet)}
                description={description}
                eyebrow="Assessment"
                title="Results"
            />
            <div className="space-y-5">
                <ResultsStandingBand tiles={tiles} />
                <ResultsTable
                    pending={pending}
                    released={released}
                    rows={rows}
                />
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <ResultsSessionHistory entries={history} />
                    <ResultsPolicyCard
                        href={queryHref}
                        policy={policy}
                    />
                </div>
                <Note tone="amber">
                    {RELEASED_NOTE}
                </Note>
            </div>
        </main>
    );
}
