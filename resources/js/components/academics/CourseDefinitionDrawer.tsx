import { Form } from '@inertiajs/react';
import { useId } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { CoreEditor } from './CoreEditor';
import { CourseDefinitionFields } from './CourseDefinitionFields';
import { CourseRevisionRecord, revisionFields } from './CourseRevisionRecord';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import {
    statusLabel,
    type AcademicCoreProps,
    type CatalogueCourse,
    type CourseRevision,
} from './academicCoreTypes';

type DrawerProps = {
    course: NonNullable<AcademicCoreProps['course']>;
    entry: CatalogueCourse;
    edit: boolean;
    approve: boolean;
    actions: Pick<AcademicCoreProps['actions'], 'revisionStore' | 'revisions'>;
    close: () => void;
};

export function CourseDefinitionDrawer({ entry, course, edit, approve, actions, close }: DrawerProps) {
    const formId = useId();
    const latest = course.revisions[0] ?? null;
    const update = latest === null ? undefined : actions.revisions[latest.id]?.update;
    const editable = edit && latest?.status === 'draft' && update !== undefined;
    const placement = entry.semester === null ? entry.level : `${entry.level} S${entry.semester}`;

    return (
        <Drawer
            title={`${course.name} · ${latest?.title ?? 'No revision recorded'}`}
            subtitle={[
                latest === null ? 'No revision' : statusLabel[latest.status],
                latest === null ? '— credit units' : `${latest.standard_units} credit units`,
                placement === null ? 'Not placed' : placement,
            ].join(' · ')}
            close={close}
            footer={
                <>
                    <Action
                        onClick={close}
                        variant="outline"
                    >
                        Close
                    </Action>
                    {editable ? (
                        <button
                            type="submit"
                            form={formId}
                            className="btn btn-primary"
                        >
                            Save
                        </button>
                    ) : (
                        <span className="flex items-center gap-2">
                            <button
                                type="button"
                                disabled
                                className="btn btn-primary"
                            >
                                Save
                            </button>
                            <span className="text-[12px] leading-relaxed text-ink-400">{saveReason(edit, latest)}</span>
                        </span>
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
                                code={course.name}
                                entry={entry}
                                latest={latest}
                                editable={editable}
                                errors={errors}
                            />
                        </FormFeedback>
                    )}
                </Form>
            ) : (
                <CourseDefinitionFields
                    code={course.name}
                    entry={entry}
                    latest={latest}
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

function saveReason(edit: boolean, latest: CourseRevision | null): string {
    if (!edit) {
        return 'This account cannot change course definitions.';
    }

    if (latest === null) {
        return 'Add a revision before saving the definition.';
    }

    return 'Only a draft revision can be edited.';
}
