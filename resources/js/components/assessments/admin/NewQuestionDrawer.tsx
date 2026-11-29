import { useState } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { QuestionForm } from '../questions/QuestionForm';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';

export function NewQuestionDrawer({
    routes,
    close,
}: {
    routes: CbtDeskData['routes'];
    close: () => void;
}) {
    const [course, setCourse] = useState<ReferenceOption | null>(null);

    return (
        <Drawer
            title="New question"
            subtitle="A question opens a bank for its course and topic"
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
                <Note amber>
                    Choose the course that owns this question. The bank is created for the topic you name.
                </Note>
            ) : (
                <QuestionForm
                    action={routes.questions}
                    hidden={{ course: course.value }}
                    submitLabel="Add question"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
            )}
        </Drawer>
    );
}