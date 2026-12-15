import { Note } from '@/components/ui/feedback/Note';
import { fileSize } from '@/lib/fileSize';
import type { DeskSubmission } from '@/types/assessments/assignments';
import type { OriginalityReport } from '@/types/assessments/originality';
import { OriginalityMatches } from './OriginalityMatches';

/** Only these two states leave a figure a marker may read; the rest say the check did not produce one. */
const scoredStates = new Set(['checked', 'partial']);

/**
 * The report itself, in the order a marker reads it: what the engine did, what it found, what it left out.
 *
 * Every sentence shown here was written by `OriginalityDeskReads`, including the one that states the limit of
 * the comparison. A figure arrives with that sentence attached rather than on its own, because a percentage
 * without its cohort is the number a marker least needs.
 */
export function OriginalityReading({ report, queue, openRow }: {
    report: OriginalityReport;
    queue: readonly DeskSubmission[];
    openRow: (row: DeskSubmission) => void;
}) {
    const { cohort } = report;
    const others = `${cohort.members} other hand-in${cohort.members === 1 ? '' : 's'}`;

    return (
        <div className="space-y-4">
            <p className="text-[13px] leading-relaxed text-ink-800">{report.reading}</p>
            {scoredStates.has(report.state) && (
                <dl className="flex flex-wrap gap-x-6 gap-y-3">
                    <div className="min-w-0">
                        <dt className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                            Similarity
                        </dt>
                        <dd className="tnum text-[15px] font-semibold">
                            {report.score === null ? 'No figure recorded' : `${report.score}%`}
                        </dd>
                    </div>
                    {report.checkedAt && (
                        <div className="min-w-0">
                            <dt className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                                Checked
                            </dt>
                            <dd className="text-[13px] text-ink-600">
                                <time dateTime={report.checkedAt}>
                                    {new Date(report.checkedAt).toLocaleString()}
                                </time>
                            </dd>
                        </div>
                    )}
                </dl>
            )}
            <section aria-label="What the comparison covered" className="space-y-1">
                <h3 className="font-semibold">What was compared</h3>
                <p className="text-[13px] text-ink-600">{`The engine looked at ${others} for this assignment.`}</p>
                {cohort.unmeasured > 0 && (
                    <p className="text-[13px] text-ink-600">
                        {`${cohort.unmeasured} of them could not be measured by this engine.`}
                    </p>
                )}
                {cohort.skipped > 0 && (
                    <p className="text-[13px] text-ink-600">
                        {`${cohort.skipped} of them were passed over without a comparison.`}
                    </p>
                )}
            </section>
            <section aria-label="Matched hand-ins" className="space-y-2">
                <h3 className="font-semibold">Matched hand-ins</h3>
                <OriginalityMatches
                    matches={report.matches}
                    queue={queue}
                    subject={report.version}
                    openRow={openRow}
                />
            </section>
            <section aria-label="Attached files" className="space-y-2">
                <h3 className="font-semibold">Attached files</h3>
                {report.files.length === 0 ? (
                    <p className="text-[13px] text-ink-500">This report records no attached file.</p>
                ) : (
                    <ul className="space-y-2">
                        {report.files.map((file, index) => (
                            <li key={`${file.name}-${index}`} className="min-w-0">
                                <p className="break-words text-[13px] font-medium text-ink-800">
                                    {file.name || 'Attached file'}
                                </p>
                                <p className="text-[12.5px] text-ink-500">
                                    {`${fileSize(file.bytes)} · ${file.reading}`}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <p className="text-[13px] leading-relaxed text-ink-600">{screening(report.aiScreening)}</p>
            {report.limitation && (
                <Note amber>{report.limitation}</Note>
            )}
            {report.note && <Note>{report.note}</Note>}
        </div>
    );
}

/** The one claim this report must not be read as carrying: no engine here screens for AI-written text. */
function screening(value: string): string {
    if (value === 'not_offered') {
        return 'The similarity figure says nothing about who or what wrote the wording. This installation '
            + 'offers no AI screening, so no judgement of that kind is being made here.';
    }

    return `AI screening standing recorded on this report: ${value}.`;
}
