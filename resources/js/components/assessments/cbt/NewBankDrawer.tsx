import { useState } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { QuestionForm } from '../questions/QuestionForm';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';

type Props = {
    routes: CbtDeskData['routes'];
    close: () => void;
};

/**
 * A bank and its first question, opened from the banks card.
 *
 * The topic is named here and only here: an existing bank keeps the name it was opened with, so the
 * add-to-bank and revise editors hold it as context instead of a field.
 */
export function NewBankDrawer({ routes, close }: Props) {
    const [course, setCourse] = useState<ReferenceOption | null>(null);

    return (
        <Drawer
            title="New bank"
            subtitle="A bank holds the questions you write for one topic"
            close={close}
        >
            <SearchableSelect
                href={routes.courses}
                name="course"
                label="Course"
                hint="Search by course code or title."
                required
                onSelect={setCourse}
            />
            {course === null ? (
                <Note tone="sky">
                    Choose the course first. A bank belongs to one course, and its topic names what the questions
                    inside it cover.
                </Note>
            ) : (
                <QuestionForm
                    action={routes.questions}
                    course={course.value}
                    figures={routes.figures}
                    submitLabel="Create bank and question"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
            )}
        </Drawer>
    );
}
