import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type { DeskSubmission } from '@/types/assessments/assignments';
import type { OriginalityMatch } from '@/types/assessments/originality';

/**
 * The matched pairs, each stated without naming the other learner.
 *
 * A match arrives as a submission-version id. That id is not a person and it is not printed: the panel says
 * "another hand-in in this assignment", which is all the report is entitled to say. When the queue the marker
 * is already working through carries that version, the marker already holds the right to mark that script, so
 * the row is offered by opening it rather than by naming it here.
 */
export function OriginalityMatches({ matches, queue, subject, openRow }: {
    matches: OriginalityMatch[];
    queue: readonly DeskSubmission[];
    subject: string;
    openRow: (row: DeskSubmission) => void;
}) {
    if (matches.length === 0) {
        return (
            <p className="text-[13px] text-ink-500">No matched hand-in was recorded for this script.</p>
        );
    }

    return (
        <ul className="space-y-3">
            {matches.map((match) => (
                <Pair
                    key={match.version}
                    match={match}
                    peer={peerForRow(match.version, queue, subject)}
                    openRow={openRow}
                />
            ))}
        </ul>
    );
}

/** The queue row for a matched version, or nothing when that script is not on this desk. */
function peerForRow(version: string, queue: readonly DeskSubmission[], subject: string): DeskSubmission | undefined {
    if (version === subject) {
        return undefined;
    }

    return queue.find((row) => row.id === version);
}

function Pair({ match, peer, openRow }: {
    match: OriginalityMatch;
    peer: DeskSubmission | undefined;
    openRow: (row: DeskSubmission) => void;
}) {
    return (
        <li className="border-t border-ink-100 pt-3">
            <div className="flex flex-wrap items-center gap-2">
                <Badge tone="slate">{score(match.score)}</Badge>
                <h4 className="text-[13px] font-semibold text-ink-800">Another hand-in in this assignment</h4>
            </div>
            <p className="mt-1 text-[12.5px] text-ink-500">{basis(match)}</p>
            {match.phrases.length > 0 && (
                <>
                    <p className="mt-2 text-[12.5px] text-ink-500">
                        Quoted from this hand-in, so you can read the wording itself:
                    </p>
                    <ul aria-label="Wording the engine quoted" className="mt-1.5 space-y-1.5">
                        {match.phrases.map((phrase, index) => (
                            <li
                                key={index}
                                className="rounded-lg bg-ink-50 px-3 py-2 text-[12.5px] leading-relaxed break-words whitespace-pre-wrap text-ink-700"
                            >
                                {`“${phrase}”`}
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {peer && (
                <div className="mt-2">
                    <Action size="sm" title="Opens that hand-in in the marking panel" onClick={() => openRow(peer)}>
                        Open that hand-in
                    </Action>
                </div>
            )}
        </li>
    );
}

/** A pair's figure, stated without a threshold this engine never published. */
function score(value: number | null): string {
    return value === null ? 'No score recorded' : `${value}% similar`;
}

/** What the engine said the match was, in its own terms rather than an interpretation of them. */
function basis(match: OriginalityMatch): string {
    if (match.kind === 'duplicate') {
        return 'Recorded as a duplicate rather than a wording comparison.';
    }

    if (match.kind === 'text') {
        if (match.sharedWords === null) {
            return 'Recorded as a wording match.';
        }

        return `Recorded as a wording match · ${match.sharedWords} shared words.`;
    }

    return `Recorded by the engine as "${match.kind}".`;
}
