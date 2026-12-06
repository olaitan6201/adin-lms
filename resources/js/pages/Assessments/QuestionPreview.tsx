import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { Head, Link } from '@inertiajs/react';
import { Note } from '@/components/ui/feedback/Note';
import { QuestionPreviewView } from '@/components/assessments/questions/QuestionPreviewView';
import type { QuestionDetail } from '@/components/assessments/contracts';

type QuestionPreviewProps = {
    offering: string;
    question: QuestionDetail;
};

export default function QuestionPreview({ offering, question }: QuestionPreviewProps) {
    const bank = `/courses/${offering}/question-banks`;

    return (
        <AssessmentWorkspace>
            <Head title="Question preview" />
            <nav aria-label="Question navigation" className="flex flex-wrap gap-5 underline">
                <Link className="text-primary underline underline-offset-4" href={bank}>
                    Question bank
                </Link>
                {!question.frozen && (
                    <Link
                        className="text-primary underline underline-offset-4"
                        href={`/courses/${offering}/questions/${question.question_id}/edit`}
                    >
                        Edit as new revision
                    </Link>
                )}
            </nav>
            <header>
                <p>Question bank · Revision {question.revision}</p>
                <h1 className="font-semibold">Author preview</h1>
                <p>Marking information is visible only to authorised question authors.</p>
            </header>
            {question.frozen && (
                <Note tone="sky">
                    An examination schedule draws on this bank, so this question is fixed. Nothing can be added,
                    changed or removed while the schedule stands.
                </Note>
            )}
            <QuestionPreviewView question={question} />
        </AssessmentWorkspace>
    );
}
