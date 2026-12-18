import { useEffect, useRef, useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import type { DeskSubmission } from '@/types/assessments/assignments';
import type { OriginalityReport as Report } from '@/types/assessments/originality';
import { OriginalityReadError, requestOriginalityReport } from './originalityRequest';
import { OriginalityReading } from './OriginalityReading';

type Phase =
    { stage: 'idle' }
    | { stage: 'loading' }
    | { stage: 'failed'; message: string }
    | { stage: 'ready'; report: Report };

/**
 * The matched-pairs report for one hand-in, opened by the marker from the marking panel.
 *
 * Read on a click rather than on mount: the panel is not what every marker wants on every script, and the
 * report door answers per submission. An aborted fetch never lands in state, so closing the drawer mid-read
 * leaves nothing behind, and a failure is said in the terms the marker can act on rather than as a status code.
 */
export function OriginalityReport({ row, queue, openRow }: {
    row: DeskSubmission;
    queue: readonly DeskSubmission[];
    openRow: (row: DeskSubmission) => void;
}) {
    const [phase, setPhase] = useState<Phase>({ stage: 'idle' });
    const request = useRef<AbortController | null>(null);
    const door = row.originalityUrl;

    useEffect(() => {
        return () => {
            request.current?.abort();
        };
    }, []);

    // The standing is on the row either way; only the reader who holds the marking right is offered the door.
    if (door === null) {
        return (
            <Card
                title="Similarity report"
                subtitle="How this hand-in sits against the other hand-ins of the assignment"
            >
                <p className="text-[13px] leading-relaxed text-ink-600">
                    The matched pairs are read from the other scripts of the assignment, so this desk shows the
                    standing and leaves the report to the teacher of the course.
                </p>
            </Card>
        );
    }

    async function read(url: string) {
        request.current?.abort();
        const controller = new AbortController();
        request.current = controller;
        setPhase({ stage: 'loading' });
        try {
            const report = await requestOriginalityReport(url, controller.signal);
            if (!controller.signal.aborted) {
                setPhase({ stage: 'ready', report });
            }
        } catch (failure) {
            if (controller.signal.aborted) {
                return;
            }

            setPhase({ stage: 'failed', message: refusalMessage(failure) });
        }
    }

    return (
        <Card
            title="Similarity report"
            subtitle="How this hand-in sits against the other hand-ins of the assignment"
        >
            <div className="space-y-3" aria-busy={phase.stage === 'loading'}>
                <p className="text-[13px] leading-relaxed text-ink-600">
                    The report is read when you ask for it. It states what the engine compared and what it
                    could not, and it never names the other learner.
                </p>
                <Action
                    variant="primary"
                    size="sm"
                    disabled={phase.stage === 'loading'}
                    onClick={() => read(door)}
                >
                    {phase.stage === 'ready' ? 'Read it again' : 'Read the report'}
                </Action>
                <p role="status" className="sr-only">
                    {announcement(phase)}
                </p>
                {phase.stage === 'loading' && (
                    <p className="text-[13px] text-ink-500">Reading the report…</p>
                )}
                {phase.stage === 'failed' && (
                    <Note tone="rose">{phase.message}</Note>
                )}
                {phase.stage === 'ready' && (
                    <OriginalityReading report={phase.report} queue={queue} openRow={openRow} />
                )}
            </div>
        </Card>
    );
}

/** The outcome of the read, said once where a screen reader is listening and again where the eye is. */
function announcement(phase: Phase): string {
    if (phase.stage === 'loading') {
        return 'Reading the similarity report.';
    }

    if (phase.stage === 'failed') {
        return phase.message;
    }

    if (phase.stage === 'ready') {
        return 'Similarity report ready.';
    }

    return '';
}

function refusalMessage(failure: unknown): string {
    if (failure instanceof OriginalityReadError) {
        return failure.message;
    }

    return 'The report could not be reached. Check your connection and ask for it again.';
}
