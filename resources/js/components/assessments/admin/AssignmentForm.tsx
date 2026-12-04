import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableMultiSelect } from '@/components/forms/SearchableMultiSelect';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import { Note } from '@/components/ui/feedback/Note';
import { Drawer } from '../Drawer';
import { Field } from '../Fields';
import { AcceptanceChecks } from './AcceptanceChecks';
import { DrawerSection } from './DrawerSection';
import { FeedbackChecks } from './FeedbackChecks';
import { FileSizeField } from './FileSizeField';
import { SubmissionWindow } from './SubmissionWindow';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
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

function toFormatOption(format: string): ReferenceOption {
    return { value: format, label: format, description: null };
}

export function AssignmentForm({ row, store, itemLookup, defaults, formats, close }: Props) {
    const isNew = row === 'new';
    const values = isNew
        ? {
              title: '',
              instructions: '',
              opensAt: defaults.opensAt,
              dueAt: defaults.closesAt,
              closesAt: defaults.closesAt,
              maxBytes: defaults.maxBytes,
              formats: defaults.formats,
              editable: defaults.editable,
              groupWork: defaults.groupWork,
              allowLate: defaults.allowLate,
              latePenalty: defaults.latePenalty,
              issueReceipt: defaults.issueReceipt,
              returnMarkedScript: defaults.returnMarkedScript,
              allowCommentThread: defaults.allowCommentThread,
              showRubricBeforeSubmission: defaults.showRubricBeforeSubmission,
          }
        : {
              title: row.title,
              instructions: row.instructions ?? '',
              opensAt: row.opensAt,
              dueAt: row.dueAt,
              closesAt: row.closesAt,
              maxBytes: row.maxBytes,
              formats: row.formats,
              editable: row.editable,
              groupWork: row.groupWork,
              allowLate: row.allowLate,
              latePenalty: row.latePenalty,
              issueReceipt: row.issueReceipt,
              returnMarkedScript: row.returnMarkedScript,
              allowCommentThread: row.allowCommentThread,
              showRubricBeforeSubmission: row.showRubricBeforeSubmission,
          };

    return (
        <Drawer
            title={isNew ? 'New assignment' : values.title}
            subtitle={isNew ? 'Settings apply to one unassigned gradebook item' : row.course}
            icon="clipboard"
            monoSubtitle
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
                        <div className="grid gap-3">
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
                        </div>
                        <RichTextField
                            name="instructions"
                            label="Instructions"
                            value={values.instructions}
                            hint="Shown to learners on the assignment page. Stored as markdown."
                        />
                        {isNew && (
                            <Field
                                name="reference"
                                type="file"
                                label="Reference file (PDF or text)"
                                optional
                            />
                        )}
                        <SubmissionWindow
                            opensAt={values.opensAt}
                            dueAt={values.dueAt}
                            closesAt={values.closesAt}
                            errors={errors}
                        />
                        <DrawerSection title="Submission limits">
                            <FileSizeField maxBytes={values.maxBytes} error={errors.max_bytes} />
                            <SearchableMultiSelect
                                name="formats[]"
                                label="Accepted formats"
                                hint="The file types a learner may upload."
                                choices={formats.map(toFormatOption)}
                                initial={values.formats.map(toFormatOption)}
                                error={errors.formats ?? errors['formats.0']}
                            />
                        </DrawerSection>
                        <DrawerSection title="Acceptance">
                            <input type="hidden" name="late_penalty" value={values.latePenalty} />
                            <AcceptanceChecks
                                allowLate={values.allowLate}
                                groupWork={values.groupWork}
                                editable={values.editable}
                            />
                        </DrawerSection>
                        <DrawerSection title="Feedback and return">
                            <FeedbackChecks
                                issueReceipt={values.issueReceipt}
                                returnMarkedScript={values.returnMarkedScript}
                                allowCommentThread={values.allowCommentThread}
                                showRubricBeforeSubmission={values.showRubricBeforeSubmission}
                            />
                        </DrawerSection>
                        <Note amber>
                            Title, window and accepted-format changes are recorded against this assignment
                            with their author and time.
                        </Note>
                        <div className="flex justify-end gap-2 border-t border-ink-100 pt-4">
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
