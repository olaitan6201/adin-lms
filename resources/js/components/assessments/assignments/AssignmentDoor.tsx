import { Form } from '@inertiajs/react';
import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Note } from '@/components/ui/feedback/Note';
import { Drawer } from '../Drawer';

type Props = {
    /** The desk's creation door: `admin.assignments.items.store` or the course desk's equivalent. */
    action: string;
    /** Scoped course lookup, present on the desk whose route does not already name an offering. */
    offeringLookup?: string | null;
    close: () => void;
};

type DoorFieldProps = {
    label: string;
    name: string;
    hint: string;
    type?: string;
    error?: string;
};

/** One required text entry on the door, with the message the desk returned for it. */
function DoorField({ label, name, hint, type = 'text', error }: DoorFieldProps) {
    const id = useId();

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} data-required="true">
                {label}
            </FieldLabel>
            <Input
                id={id}
                name={name}
                type={type}
                required
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-hint ${id}-error` : `${id}-hint`}
                step={type === 'number' ? 'any' : undefined}
                min={type === 'number' ? '0' : undefined}
            />
            <p className="text-sm text-ink-500" id={`${id}-hint`}>
                {hint}
            </p>
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}

/**
 * The desk's creation door. It asks only for what the person setting the assignment decides on the spot —
 * the title and the maximum, plus the course on the officer desk, where the offering is chosen from the
 * scoped lookup rather than typed. The item lands on the desk as pending and its settings and rubric are
 * recorded on its own form.
 */
export function AssignmentDoor({ action, offeringLookup, close }: Props) {
    return (
        <Drawer
            title="New assignment"
            subtitle="Name the assignment and set its maximum."
            icon="clipboard"
            close={close}
        >
            <Form
                action={action}
                method="post"
                options={{ preserveScroll: true }}
                onSuccess={() => close()}
            >
                {({ processing, errors }) => (
                    <FormFeedback errors={errors}>
                        <div className="grid gap-3">
                            {offeringLookup ? (
                                <SearchableSelect
                                    href={offeringLookup}
                                    name="offering"
                                    label="Course offering"
                                    hint="Search by course code, course title or offering reference."
                                    required
                                    error={errors.offering}
                                />
                            ) : null}
                            <DoorField
                                label="Title"
                                name="title"
                                hint="As learners and markers will see it."
                                error={errors.title}
                            />
                            <DoorField
                                label="Maximum mark"
                                name="maximum"
                                type="number"
                                hint="The whole mark this assignment is worth on its own."
                                error={errors.maximum}
                            />
                        </div>
                        <Note>
                            The assignment appears on the desk awaiting its settings. Open it to record the
                            submission window, accepted files, rules and marking rubric.
                        </Note>
                        <div className="flex justify-end gap-2 border-t border-ink-100 pt-4">
                            <Button type="button" variant="outline" onClick={close}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Creating…' : 'Create assignment'}
                            </Button>
                        </div>
                    </FormFeedback>
                )}
            </Form>
        </Drawer>
    );
}
