import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '../Drawer';
import { QuestionForm } from '../questions/QuestionForm';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';
import type { CbtBank, CbtEditableQuestion } from '@/types/assessments/cbtBank';

type Props = {
    bank: CbtBank;
    routes: CbtDeskData['routes'];
    /** The question being revised, or null while a new one is filed. */
    question: CbtEditableQuestion | null;
    close: () => void;
    back: () => void;
};

export function BankEditor({ bank, routes, question, close, back }: Props) {
    const course = `${bank.course} · ${bank.courseTitle}`;

    return (
        <Drawer
            title={question === null ? 'Add question' : 'Revise question'}
            subtitle={bank.topic}
            close={close}
        >
            {question === null ? (
                <QuestionForm
                    action={routes.questions}
                    bank={bank.id}
                    bankTopic={bank.topic}
                    bankCourse={course}
                    figures={routes.figures}
                    submitLabel="Add question"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
            ) : (
                <QuestionForm
                    action={question.update}
                    method="put"
                    initial={question.values}
                    bankTopic={bank.topic}
                    bankCourse={course}
                    revision={question.revision}
                    figures={routes.figures}
                    submitLabel="Save revision"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
            )}
            <Action onClick={back}>Back to bank</Action>
        </Drawer>
    );
}
