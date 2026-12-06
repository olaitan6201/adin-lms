import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Head, Link } from '@inertiajs/react';
import { Note } from '@/components/ui/feedback/Note';
import { QuestionForm } from '@/components/assessments/questions/QuestionForm';
import { QuestionPreviewView } from '@/components/assessments/questions/QuestionPreviewView';
import type { QuestionDetail } from '@/components/assessments/contracts';

type Props = {
    offering: string;
    question: string;
    topic: string;
    revision: number;
    /** Whether a schedule fixes this question, which closes the revision door entirely. */
    frozen: boolean;
    values: QuestionDetail;
    /** Where the editor stores a picture attached to a question text. */
    figures: string;
};

export default function QuestionEdit({ offering, question, topic, revision, frozen, values, figures }: Props) {
    const bank = `/courses/${offering}/question-banks`;

    return (
        <AssessmentWorkspace>
            <Head title="Edit question" />
            <nav aria-label="Question navigation" className="flex flex-wrap gap-5 underline">
                <Link className="text-primary underline underline-offset-4" href={bank}>
                    Question bank
                </Link>
                <Link
                    className="text-primary underline underline-offset-4"
                    href={`/courses/${offering}/questions/${question}`}
                >
                    Preview
                </Link>
            </nav>
            <header>
                <p>Question bank · {topic}</p>
                <h1 className="font-semibold">Edit question</h1>
                {frozen
                    ? <p>An examination schedule draws on this bank, so the question is fixed.</p>
                    : <p>Saving appends a revision. A paper already issued keeps the version it was drawn from.</p>}
            </header>
            {frozen && (
                <Note tone="sky">
                    Nothing can be added, changed or removed in this bank while the schedule stands. The question
                    below is shown as it is fixed.
                </Note>
            )}
            {frozen
                ? <QuestionPreviewView question={values} />
                : (
                    <QuestionForm
                        action={`/courses/${offering}/questions/${question}`}
                        method="put"
                        initial={values}
                        bankTopic={topic}
                        revision={revision}
                        figures={figures}
                        submitLabel="Save new revision"
                        cancelHref={bank}
                    />
                )}
        </AssessmentWorkspace>
    );
}
