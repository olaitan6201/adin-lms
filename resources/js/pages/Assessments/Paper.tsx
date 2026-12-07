import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Head } from '@inertiajs/react';

import { FinalReview } from '@/components/assessments/exams/FinalReview';
import { IntegrityNotice, type IntegrityPolicy } from '@/components/assessments/exams/IntegrityNotice';
import { PaperAccessCard } from '@/components/assessments/exams/PaperAccessCard';
import { PaperControls } from '@/components/assessments/exams/PaperControls';
import { PaperNavigator } from '@/components/assessments/exams/PaperNavigator';
import { PaperQuestionCard } from '@/components/assessments/exams/PaperQuestionCard';
import { Note } from '@/components/ui/feedback/Note';
import { Toaster } from '@/components/ui/feedback/Toaster';
import { usePaperProgress } from '@/components/assessments/exams/usePaperProgress';
import { usePaperReveal } from '@/components/assessments/exams/usePaperReveal';
import type { PaperAttempt, PaperQuestion } from '@/components/assessments/exams/paperProps';

const HEADER_NOTE = 'Your responses are saved as you work. The paper closes automatically when the access window expires.';
const CLOSING_NOTE = 'Answers are saved continuously. Leaving the page does not clear your work, but the paper still closes when the access window expires.';

type Props = {
    attempt: PaperAttempt;
    questions: PaperQuestion[];
    title: string;
    integrity: IntegrityPolicy;
};

/**
 * The paper as the learner sits it: one question revealed at a time, the window and the palette beside it,
 * and every answer mounted and saving whether or not it is on screen.
 *
 * Nothing here decides anything about the attempt. The server owns the deadline, the saved answers and the
 * submission, so this page reports the window it was given, the saves it saw acknowledged, and tells the
 * learner to reload when the window has run out.
 */
export default function Paper({ attempt, questions, title, integrity }: Props) {
    const { change, progress, saving, acknowledgedAt } = usePaperProgress(questions);
    const { revealed, rememberPanel, reveal, step } = usePaperReveal(questions);
    const active = attempt.state === 'active';
    const pending = questions.some(({ id }) => !progress[id] || progress[id].dirty);
    const answered = questions.filter(({ id }) => progress[id]?.answered).length;

    return (
        <AssessmentWorkspace
            onCopy={(event) => {
                if (active && integrity.prevent_copy) {
                    event.preventDefault();
                }
            }}
        >
            <Head title={`${title} — examination`} />
            <header className="space-y-2 border-b pb-5">
                <p className="text-sm font-medium text-muted-foreground">Examination paper</p>
                <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                <p>{HEADER_NOTE}</p>
                <p>Status: {attempt.state}</p>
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
                        saving={saving}
                        acknowledgedAt={acknowledgedAt}
                    />
                    <PaperNavigator
                        questions={questions}
                        progress={progress}
                        revealed={revealed}
                        onReveal={reveal}
                    />
                    <IntegrityNotice
                        policy={integrity}
                        active={active}
                        attempt={attempt.id}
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
