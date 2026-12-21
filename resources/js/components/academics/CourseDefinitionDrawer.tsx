import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { CourseDefinitionFields } from './CourseDefinitionFields';
import { CurriculumDecisionForm } from './CurriculumDecisionForm';
import { statusLabel, type AcademicCoreProps } from './academicCoreTypes';

type DrawerProps = {
    course: NonNullable<AcademicCoreProps['course']>;
    close: () => void;
};

export function CourseDefinitionDrawer({ course, close }: DrawerProps) {
    const entry = course.revision;
    const definition = entry === null ? course.definition : {
        ...course.definition,
        title: entry.title,
        units: entry.units,
        description: entry.description,
        learning_outcomes: entry.learning_outcomes,
        state: entry.status,
    };
    const subtitle = entry === null ? 'Course identity and catalogue placement'
        : `Revision ${entry.number} · ${statusLabel[entry.status]} · ${entry.units} credit units`;

    return (
        <Drawer
            title={`${course.name} · ${definition.title ?? 'Untitled course'}`}
            subtitle={subtitle}
            close={close}
            footer={<Action onClick={close} variant="outline">Close</Action>}
        >
            <CourseDefinitionFields entry={definition} />
            {entry === null ? (
                <p className="text-sm text-muted-foreground">No course revision recorded.</p>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {entry.approved_by ? `Approved ${entry.approved} by ${entry.approved_by}` : 'Not approved'}
                    </p>
                    <CurriculumDecisionForm status={entry.status} actions={entry.actions} />
                </>
            )}
        </Drawer>
    );
}
