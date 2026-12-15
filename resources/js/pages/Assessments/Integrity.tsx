import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { ConditionsPanel } from '@/components/assessments/exams/ConditionsPanel';
import { Head } from '@inertiajs/react';
import { ProctorFrames } from '@/components/assessments/exams/ProctorFrames';
import { SebConditions } from '@/components/assessments/cbt/SebConditions';
import type { SebDesk } from '@/types/assessments/seb';
import type { IntegrityCandidate, IntegrityDeskPolicy } from '@/types/assessments/proctoring';
import {
    VisibilityObservations,
    type VisibilitySignals,
} from '@/components/assessments/exams/VisibilityObservations';

const FRAMES_NOTE = 'Frames the candidate allowed this page to take, newest first. A camera was never a verdict: '
    + 'these are read beside the signals, and their absence says only that a device sent nothing.';

type Props = {
    exam: string;
    title: string;
    policy: IntegrityDeskPolicy;
    seb: SebDesk;
    locked: boolean;
    candidates: IntegrityCandidate[];
    signals: VisibilitySignals;
};

export default function Integrity({ exam, title, policy, seb, locked, candidates, signals }: Props) {
    const url = `/examinations/${exam}/integrity`;
    const recording = policy.record_snapshots === true;
    return (
        <AssessmentWorkspace>
            <Head title={`Exam conditions · ${title}`} />
            <header className="space-y-3 border-b pb-5">
                <p className="text-sm font-medium text-muted-foreground">Invigilation · {title}</p>
                <h1 className="text-3xl font-semibold tracking-tight">Exam conditions</h1>
                <p>
                    Set browser controls before the first attempt. These controls cannot verify identity or
                    monitor other devices.
                </p>
            </header>
            <div className="assessment-split">
                <div className="assessment-panel">
                    <ConditionsPanel
                        policy={policy}
                        locked={locked}
                        url={url}
                    />
                </div>
                <VisibilityObservations signals={signals} url={url} />
            </div>
            <div className="mt-5">
                <SebConditions
                    seb={seb}
                    integrityUrl={url}
                    locked={locked}
                />
            </div>
            <section className="assessment-panel mt-5 space-y-3">
                <h2 className="text-xl font-semibold tracking-tight">Camera frames</h2>
                <p>{FRAMES_NOTE}</p>
                {!candidates.length && <p>No attempt has been recorded for this sitting yet.</p>}
                {candidates.map((candidate) => (
                    <ProctorFrames
                        key={candidate.attempt}
                        candidate={candidate}
                        recording={recording}
                    />
                ))}
            </section>
        </AssessmentWorkspace>
    );
}
