import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Head } from '@inertiajs/react';
import { useRef } from 'react';

import { FinalReview } from '@/components/assessments/exams/FinalReview';
import { IntegrityNotice } from '@/components/assessments/exams/IntegrityNotice';
import { PaperAccessCard } from '@/components/assessments/exams/PaperAccessCard';
import { PaperControls } from '@/components/assessments/exams/PaperControls';
import { PaperNavigator } from '@/components/assessments/exams/PaperNavigator';
import { PaperQuestionCard } from '@/components/assessments/exams/PaperQuestionCard';
import { SebExit } from '@/components/assessments/exams/SebNotice';
import { Note } from '@/components/ui/feedback/Note';
import { Toaster } from '@/components/ui/feedback/Toaster';
import { useExamLockdown } from '@/components/assessments/exams/useExamLockdown';
import { useExamSnapshots } from '@/components/assessments/exams/useExamSnapshots';
import { usePaperProgress } from '@/components/assessments/exams/usePaperProgress';
import { usePaperReveal } from '@/components/assessments/exams/usePaperReveal';
import type { SebHall } from '@/types/assessments/seb';
import type { SnapshotSettings } from '@/types/assessments/proctoring';
import type { IntegrityPolicy } from '@/types/student/exams';
import type { PaperAttempt, PaperQuestion } from '@/components/assessments/exams/paperProps';

const HEADER_NOTE = 'Your responses are saved as you work. The paper closes automatically when the access window expires.';
const CLOSING_NOTE = 'Answers are saved continuously. Leaving the page does not clear your work, but the paper still closes when the access window expires.';

/** A sitting that never armed the camera is the ordinary case: no interval to keep and nothing to upload. */
const RECORDS_NOTHING: SnapshotSettings = { armed: false, intervalSeconds: 0, retentionDays: 0, uploadUrl: '' };

type Props = {
    attempt: PaperAttempt;
    questions: PaperQuestion[];
    title: string;
    integrity: IntegrityPolicy;
    /** The camera condition the hall armed, absent while a sitting records no frames. */
    snapshot?: SnapshotSettings;
    /** The sitting's Safe Exam Browser condition, absent while the sitting asks for no particular client. */
    seb?: SebHall;
};

/**
 * The paper as the learner sits it: one question revealed at a time, the window and the palette beside it,
 * and every answer mounted and saving whether or not it is on screen.
 *
 * Nothing here decides anything about the attempt. The server owns the deadline, the saved answers and the
 * submission, so this page reports the window it was given, the saves it saw acknowledged, and tells the
 * learner to reload when the window has run out or the hall has ended the sitting.
 *
 * The conditions the hall set are honoured inside `useExamLockdown`, which is given this page's own shell so
 * the full-screen condition and the copy rule apply to the paper and not to the portal around it. The camera
 * condition runs beside it in `useExamSnapshots`, which takes a frame only for a sitting the hall armed and a
 * candidate who allowed it, and goes cold the moment the paper stops being live.
 *
 * The Safe Exam Browser condition is stated rather than enforced here: `PaperAccessCard` carries the ask and the
 * addresses a candidate needs while the paper is open, and the finished page carries the way out. Both read the
 * sitting's own `seb.required`, and nothing on this page claims to know which client it is running in.
 */
export default function Paper({ attempt, questions, title, integrity, snapshot, seb }: Props) {
    const shell = useRef<HTMLElement>(null);
    const { change, progress, saving, acknowledgedAt } = usePaperProgress(questions);
    const { revealed, rememberPanel, reveal, step } = usePaperReveal(questions);
    const active = attempt.state === 'active';
    const lockdown = useExamLockdown({
        attempt: attempt.id,
        active,
        policy: integrity,
        shell,
    });
    const settings = snapshot ?? RECORDS_NOTHING;
    const snapshots = useExamSnapshots({
        settings,
        active: active && !lockdown.ended,
    });
    const pending = questions.some(({ id }) => !progress[id] || progress[id].dirty);
    const answered = questions.filter(({ id }) => progress[id]?.answered).length;

    return (
        <AssessmentWorkspace ref={shell}>
            <Head title={`${title} — examination`} />
            <header className="space-y-2 border-b pb-5">
                <p className="text-sm font-medium text-muted-foreground">Examination paper</p>
                <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                <p>{HEADER_NOTE}</p>
                <p>Status: {attempt.state}</p>
                {!active && (
                    <SebExit
                        seb={seb}
                        paperUrl={`/attempts/${attempt.id}`}
                    />
                )}
                {active && (
                    <div className="flex flex-wrap items-center gap-2">
                        <FinalReview
                            attempt={attempt.id}
                            expires={attempt.expires_at}
                            total={questions.length}
                            pending={pending}
                            answered={answered}
                        />
                    </div>
                )}
            </header>
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                <div className="space-y-5 xl:col-span-4">
                    <PaperAccessCard
                        attempt={attempt}
                        questionCount={questions.length}
                        integrity={integrity}
                        active={active}
                        hallEnded={lockdown.ended}
                        saving={saving}
                        acknowledgedAt={acknowledgedAt}
                        seb={seb}
                    />
                    <PaperNavigator
                        questions={questions}
                        progress={progress}
                        revealed={revealed}
                        onReveal={reveal}
                    />
                    <IntegrityNotice
                        policy={integrity}
                        lockdown={lockdown}
                        snapshot={settings}
                        snapshots={snapshots}
                    />
                </div>
                <div className="space-y-5 xl:col-span-8">
                    {questions.map((question, index) => (
                        <PaperQuestionCard
                            key={question.id}
                            question={question}
                            index={index}
                            total={questions.length}
                            attempt={attempt.id}
                            active={active}
                            revealed={index === revealed}
                            onProgress={change}
                            onPanel={rememberPanel}
                        />
                    ))}
                    <PaperControls
                        index={revealed}
                        total={questions.length}
                        onStep={step}
                    />
                </div>
            </div>
            <Note tone="amber">{CLOSING_NOTE}</Note>
            <Toaster />
        </AssessmentWorkspace>
    );
}
