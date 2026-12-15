import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { Head } from '@inertiajs/react';
import { Post } from '@/components/assessments/Post';
import { ProctorFrames } from '@/components/assessments/exams/ProctorFrames';
import type { IntegrityCandidate, IntegrityDeskPolicy } from '@/types/assessments/proctoring';
import {
    VisibilityObservations,
    type VisibilitySignals,
} from '@/components/assessments/exams/VisibilityObservations';

const FRAMES_NOTE = 'Frames the candidate allowed this page to take, newest first. A camera was never a verdict: '
    + 'these are read beside the signals, and their absence says only that a device sent nothing.';

const CAMERA_NOTE = 'The candidate is told the interval and the retention, and a camera runs only after they '
    + 'allow it. Declining is recorded as a gap on this page and costs the candidate no mark.';

/** A condition the desk may clear, and the words that name it on the form. */
type Condition = {
    name: 'observe_visibility' | 'prevent_copy' | 'record_snapshots';
    label: string;
};

const CONDITIONS: Condition[] = [
    {
        name: 'observe_visibility',
        label: 'Record when the exam page becomes hidden',
    },
    {
        name: 'prevent_copy',
        label: 'Prevent copying from the active exam page',
    },
    {
        name: 'record_snapshots',
        label: 'Keep a still camera frame from each candidate while their paper runs',
    },
];

type Props = {
    exam: string;
    title: string;
    policy: IntegrityDeskPolicy;
    locked: boolean;
    candidates: IntegrityCandidate[];
    signals: VisibilitySignals;
};

export default function Integrity({ exam, title, policy, locked, candidates, signals }: Props) {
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
                    {locked ? (
                        <section className="min-w-0 space-y-3">
                            <h2 className="text-xl font-semibold tracking-tight">Conditions in effect</h2>
                            <p>An attempt has started. Conditions are now fixed for this exam.</p>
                            <p>
                                Page visibility recording: {policy.observe_visibility ? 'on' : 'off'} · Copy
                                restriction: {policy.prevent_copy ? 'on' : 'off'}
                            </p>
                            <p>
                                {policy.record_snapshots
                                    ? 'Camera frames are armed for this sitting: the candidate is told the interval and the retention before a camera runs.'
                                    : 'This sitting does not record camera frames.'}
                            </p>
                        </section>
                    ) : (
                        <Post url={url} button="Save exam conditions">
                            <h2 className="font-semibold">Sitting controls</h2>
                            {CONDITIONS.map((condition) => (
                                <Label
                                    key={condition.name}
                                    className="flex items-start gap-3 leading-normal"
                                >
                                    {/* The unchecked box sends nothing on its own, so the off answer travels beside it. */}
                                    <input type="hidden" name={condition.name} value="0" />
                                    <Checkbox
                                        name={condition.name}
                                        value="1"
                                        defaultChecked={policy[condition.name]}
                                        className="mt-0.5"
                                    />
                                    {condition.label}
                                </Label>
                            ))}
                            <p className="text-sm text-ink-500">{CAMERA_NOTE}</p>
                        </Post>
                    )}
                </div>
                <VisibilityObservations signals={signals} url={url} />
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
