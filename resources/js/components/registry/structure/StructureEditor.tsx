import { useId } from 'react';
import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { RecordField } from '@/components/academics/RecordField';
import { field, type Field } from '@/components/academics/RecordForm';
import { Action } from '@/components/ui/controls/Action';
import { MountedDialog } from '@/components/ui/overlays/MountedDialog';
import type { Selection, StructureProps } from './liveRecords';

const fields: Field[] = [
    field('label', 'Session label'),
    { name: 'starts_on', label: 'Resumption date', type: 'date' },
    { name: 'ends_on', label: 'Session end', type: 'date' },
];

export function StructureEditor({ selection, structure, close, saved }: {
    selection: Selection;
    structure: StructureProps;
    close: () => void;
    saved: () => void;
}) {
    const titleId = useId();
    const record = selection.record;
    const values: Record<string, unknown> = { ...record };
    const action = record ? `${structure.actions.sessions}/${record.id}` : structure.actions.sessions;

    return (
        <MountedDialog
            labelledBy={titleId}
            close={close}
            className="fixed inset-y-0 right-0 ml-auto mr-0 h-dvh max-h-none w-full max-w-[560px] border-l border-ink-100 bg-white p-0 shadow-xl backdrop:bg-ink-950/45"
        >
            <Form
                action={action}
                method={record ? 'patch' : 'post'}
                onSuccess={saved}
                className="flex h-full max-h-dvh flex-col"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="border-b border-ink-100 p-5">
                            <h2 id={titleId} className="text-base font-semibold text-ink-900">
                                {record ? 'Manage session' : 'Add session'}
                            </h2>
                        </div>
                        <div className="flex-1 space-y-4 overflow-auto p-5">
                            <FormFeedback errors={errors}>
                                {fields.map(item => (
                                    <RecordField
                                        key={item.name}
                                        field={{ ...item, initial: String(values[item.name] ?? '') }}
                                        error={errors[item.name]}
                                    />
                                ))}
                            </FormFeedback>
                        </div>
                        <div className="flex justify-end gap-2 border-t border-ink-100 p-4">
                            <Action onClick={close} variant="outline">Cancel</Action>
                            <button className="btn btn-primary" type="submit" disabled={processing}>
                                {record ? 'Save changes' : 'Add session'}
                            </button>
                        </div>
                    </>
                )}
            </Form>
        </MountedDialog>
    );
}
