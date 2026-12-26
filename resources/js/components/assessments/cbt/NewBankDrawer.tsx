import { useState } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { CopyBankSection } from './CopyBankSection';
import { QuestionForm } from '../questions/QuestionForm';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';
import type { CbtBlueprintBank } from '@/types/assessments/cbtBank';

type Props = {
    routes: CbtDeskData['routes'];
    close: () => void;
};

/** The course uuid the desk's lookups and the bank copy name. */
function courseId(course: ReferenceOption): string {
    return course.record ?? course.value;
}

/**
 * A bank and its first question, opened from the banks card.
 *
 * The topic is named here and only here: an existing bank keeps the name it was opened with, so the
 * add-to-bank and revise editors hold it as context instead of a field. A bank of the same course can be
 * copied first, which names the new bank's questions for it.
 */
export function NewBankDrawer({ routes, close }: Props) {
    const [course, setCourse] = useState<ReferenceOption | null>(null);
    const [copied, setCopied] = useState<CbtBlueprintBank | null>(null);

    function chooseCourse(option: ReferenceOption | null) {
        setCourse(option);
        setCopied(null);
    }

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
                onSelect={chooseCourse}
            />
            {course === null ? (
                <Note tone="sky">
                    Choose the course first. A bank belongs to one course, and its topic names what the questions
                    inside it cover.
                </Note>
            ) : (
                <>
                    <CopyBankSection
                        action={routes.copyBank}
                        banks={routes.banks}
                        course={courseId(course)}
                        onCopied={setCopied}
                    />
                    <QuestionForm
                        action={routes.questions}
                        course={copied === null ? course.value : undefined}
                        bank={copied?.id}
                        bankTopic={copied?.title}
                        figures={routes.figures}
                        submitLabel={copied === null ? 'Create bank and question' : 'Add a question to the copied bank'}
                        cancelHref={routes.page}
                        onSuccess={close}
                    />
                </>
            )}
        </Drawer>
    );
}
