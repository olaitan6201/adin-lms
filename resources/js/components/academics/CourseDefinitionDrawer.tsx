import { Form } from '@inertiajs/react';
import { useId } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { CoreEditor } from './CoreEditor';
import { CourseDefinitionFields } from './CourseDefinitionFields';
import { CourseRevisionRecord, revisionFields } from './CourseRevisionRecord';
import type { Choice } from './RecordForm';
import { statusLabel, type AcademicCoreProps, type CatalogueCourse } from './academicCoreTypes';

type DrawerProps = {
    course: NonNullable<AcademicCoreProps['course']>;
    entry: CatalogueCourse;
    levels: Choice[];
    edit: boolean;
    approve: boolean;
    actions: Pick<AcademicCoreProps['actions'], 'revisionStore' | 'revisions' | 'definitions'>;
    close: () => void;
};

export function CourseDefinitionDrawer({ entry, course, levels, edit, approve, actions, close }: DrawerProps) {
    const formId = useId();
    const update = actions.definitions[course.id];
    const editable = edit && entry.editable && update !== undefined;

    return (
        <Drawer
            title={`${course.name} · ${entry.title ?? 'Untitled course'}`}
            subtitle={subtitle(entry)}
            close={close}
            footer={
                <>
                    <Action
                        onClick={close}
                        variant="outline"
                    >
                        Close
                    </Action>
                    {editable && update ? (
                        <button
                            type="submit"
                            form={formId}
                            className="btn btn-primary"
                        >
                            Save
                        </button>
                    ) : (
                        <button
                            type="button"
                            disabled
                            title={saveHint(edit, entry)}
                            className="btn btn-primary"
                        >
                            Save
                        </button>
                    )}
                </>
            }
        >
            {editable && update ? (
                <Form
                    id={formId}
                    action={update}
                    method="patch"
                    className="space-y-4"
                >
                    {({ errors }) => (
                        <FormFeedback errors={errors}>
                            <CourseDefinitionFields
                                entry={entry}
                                levels={levels}
                                editable={editable}
                                errors={errors}
                            />
                        </FormFeedback>
                    )}
                </Form>
            ) : (
                <CourseDefinitionFields
                    entry={entry}
                    levels={levels}
                    editable={false}
                />
            )}
            <section className="space-y-3 border-t border-ink-100 pt-4">
                <h3 className="text-[13px] font-semibold text-ink-800">Revision history</h3>
                {course.revisions.length === 0 ? (
                    <p className="text-[13px] text-ink-500">No revisions have been recorded for this course.</p>
                ) : (
                    <ol>
                        {course.revisions.map((revision) => (
                            <CourseRevisionRecord
                                key={revision.id}
                                revision={revision}
                                actions={actions.revisions[revision.id]}
                                edit={edit}
                                approve={approve}
                            />
                        ))}
                    </ol>
                )}
                {edit && actions.revisionStore && (
                    <CoreEditor
                        title="New course revision"
                        submit="Add revision"
                        action={actions.revisionStore}
                        fields={revisionFields()}
                    />
                )}
            </section>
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

function saveHint(edit: boolean, entry: CatalogueCourse): string {
    if (!edit) {
        return 'This account cannot change course definitions.';
    }

    if (entry.entry_id === null) {
        return 'Place the course in a curriculum version before saving the definition.';
    }

    return 'Only a course in a draft curriculum version can be edited here.';
}
