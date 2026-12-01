import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { CourseDefinitionFields } from './CourseDefinitionFields';
import { statusLabel, type AcademicCoreProps, type CatalogueCourse } from './academicCoreTypes';

type DrawerProps = {
    course: NonNullable<AcademicCoreProps['course']>;
    entry: CatalogueCourse;
    close: () => void;
};

export function CourseDefinitionDrawer({ entry, course, close }: DrawerProps) {
    return (
        <Drawer
            title={`${course.name} · ${entry.title ?? 'Untitled course'}`}
            subtitle={subtitle(entry)}
            close={close}
            footer={
                <Action
                    onClick={close}
                    variant="outline"
                >
                    Close
                </Action>
            }
        >
            <CourseDefinitionFields entry={entry} />
        </Drawer>
    );
}

function subtitle(entry: CatalogueCourse): string {
    const placement = entry.level === null
        ? 'Not placed'
        : entry.semester === null
            ? `Level ${entry.level}`
            : `Level ${entry.level}, Semester ${entry.semester}`;

    return [
        entry.state === null ? null : statusLabel[entry.state],
        entry.units === null ? null : `${entry.units} credit units`,
        placement,
    ].filter(Boolean).join(' · ');
}
