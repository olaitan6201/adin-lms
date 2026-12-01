import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelectOption } from '@/components/ui/native-select';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Drawer } from '../Drawer';
import { Field } from '../Fields';
import { ValidatedSelect, ValidatedTextarea } from '../ValidatedFields';
import { Note } from '@/components/ui/feedback/Note';
import type {
    AssignmentDefaults,
    DeskAssignment,
} from '@/types/assessments/assignments';

type Props = {
    row: DeskAssignment | 'new';
    store: string;
    itemLookup: string;
    defaults: AssignmentDefaults;
    formats: string[];
    close: () => void;
};

export function AssignmentForm({ row, store, itemLookup, defaults, formats, close }: Props) {
    const isNew = row === 'new';
    const values = isNew
        ? {
              title: '',
              instructions: '',
              opensAt: defaults.opensAt,
              dueAt: defaults.closesAt,
              closesAt: defaults.closesAt,
              maxBytes: String(defaults.maxBytes),
              formats: defaults.formats,
              editable: defaults.editable,
              groupWork: defaults.groupWork,
              allowLate: defaults.allowLate,
          }
        : {
              title: row.title,
              instructions: row.instructions ?? '',
              opensAt: row.opensAt,
              dueAt: row.dueAt,
              closesAt: row.closesAt,
              maxBytes: String(row.maxBytes),
              formats: row.formats,
              editable: row.editable,
              groupWork: row.groupWork,
              allowLate: row.allowLate,
          };

    return (
        <Drawer
            title={isNew ? 'New assignment' : values.title}
            subtitle={isNew ? 'Settings apply to one unassigned gradebook item' : row.course}
            close={close}
        >
            <Form
                action={isNew ? store : row.update}
                method={isNew ? 'post' : 'put'}
                className="space-y-4"
                options={{ preserveScroll: true }}
                onSuccess={() => close()}
            >
                {({ processing, errors }) => (
                    <FormFeedback errors={errors}>
                        {isNew && (
                            <SearchableSelect
                                href={itemLookup}
                                name="item"
                                label="Assessment item"
                                hint="Only assignment items without settings are listed."
                                required
                                error={errors.item}
                            />
                        )}
                        <Field label="Title" name="title" value={values.title} />
                        <Label className="grid min-w-0 gap-2 leading-normal">
                            Instructions
                            <ValidatedTextarea
                                name="instructions"
                                defaultValue={values.instructions}
                                required
                            />
                        </Label>
                        <fieldset className="grid min-w-0 gap-4 rounded-lg border p-4">
                            <legend className="px-1 text-base font-semibold">Submission window</legend>
                            <div className="grid gap-3 md:grid-cols-3">
                                <Field
                                    label="Opens (server time)"
                                    name="opens_at"
                                    type="datetime-local"
                                    value={values.opensAt}
                                />
                                <Field
                                    label="Due (server time)"
                                    name="due_at"
                                    type="datetime-local"
                                    value={values.dueAt}
                                />
                                <Field
                                    label="Closes (server time)"
                                    name="closes_at"
                                    type="datetime-local"
                                    value={values.closesAt}
                                />
                            </div>
                        </fieldset>
                        <Field
                            label="Maximum file size in bytes"
                            name="max_bytes"
                            type="number"
                            value={values.maxBytes}
                        />
                        <Label className="grid min-w-0 gap-2 leading-normal">
                            Accepted formats
                            <ValidatedSelect
                                className="h-auto min-h-32 w-full"
                                multiple
                                name="formats[]"
                                defaultValue={values.formats}
                                required
                            >
                                {formats.map((format) => (
                                    <NativeSelectOption key={format}>{format}</NativeSelectOption>
                                ))}
                            </ValidatedSelect>
                        </Label>
                        <Label className="flex items-center gap-3 leading-normal">
                            <Checkbox name="allow_late" value="1" defaultChecked={values.allowLate} />
                            Allow late submissions until close
                        </Label>
                        <Label className="flex items-center gap-3 leading-normal">
                            <Checkbox name="group_work" value="1" defaultChecked={values.groupWork} />
                            Group work
                        </Label>
                        <Label className="flex items-center gap-3 leading-normal">
                            <Checkbox name="editable" value="1" defaultChecked={values.editable} />
                            Accept revisions
                        </Label>
                        {isNew && (
                            <Field
                                name="reference"
                                type="file"
                                label="Reference file (PDF or text)"
                                optional
                            />
                        )}
                        <Note amber>
                            Title, window and accepted-format changes are recorded against this assignment with
                            their author and time.
                        </Note>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving…' : 'Save'}
                            </Button>
                        </div>
                    </FormFeedback>
                )}
            </Form>
        </Drawer>
    );
}