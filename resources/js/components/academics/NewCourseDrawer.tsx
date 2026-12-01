import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { RecordField } from './RecordField';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import type { Choice } from './RecordForm';

export function NewCourseDrawer({ departments, action, close }: {
    departments: Choice[];
    action: string;
    close: () => void;
}) {
    return (
        <Drawer
            title="Add a course"
            subtitle="Register the course identity before its first revision."
            close={close}
        >
            <Form
                action={action}
                method="post"
                onSuccess={close}
                className="space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <FormFeedback errors={errors}>
                            <div className="space-y-4">
                                <RecordField
                                    field={{ name: 'department_id', label: 'Department', options: departments }}
                                    error={errors.department_id}
                                />
                                <RecordField
                                    field={{ name: 'code', label: 'Course code' }}
                                    error={errors.code}
                                />
                            </div>
                        </FormFeedback>
                        <div className="flex justify-end gap-2">
                            <Action
                                onClick={close}
                                variant="outline"
                            >
                                Close
                            </Action>
                            <button
                                type="submit"
                                className="btn btn-primary"
                                disabled={processing}
                            >
                                Save course
                            </button>
                        </div>
                    </>
                )}
            </Form>
        </Drawer>
    );
}
