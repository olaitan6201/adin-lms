import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Button } from '@/components/ui/button';
import { EntryScalars } from './EntryScalars';
import type { Choice } from './RecordForm';
import type { Entry } from './catalogueTypes';

type Props = {
    action: string;
    method: 'post' | 'patch';
    label: string;
    saved: string;
    levels: Choice[];
    entry?: Entry;
    /** The lookup href, offered only while a course is being assigned to the version. */
    courseOptions?: string;
    onCancelled?: () => void;
};

/**
 * The curriculum editor's field set for one course of a version: assign one, or revise an entry already made.
 *
 * The picker posts the course *code* rather than the uuid it holds as its own value, because
 * {@see \App\Services\Academics\CurriculumDraftEditing} names the catalogue record by code and refuses a code the
 * version already carries. An assigned entry is never repointed, so revising has no picker at all.
 */
export function EntryForm({
    action,
    method,
    label,
    saved,
    levels,
    entry,
    courseOptions,
    onCancelled,
}: Props) {
    const [code, setCode] = useState(entry?.code ?? '');

    function chosen(option: ReferenceOption | null) {
        setCode(option?.description ?? '');
    }

    return (
        <Form
            action={action}
            method={method}
            options={{ preserveScroll: true }}
            className="grid gap-4 border-l-2 border-border pl-4"
        >
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    {courseOptions && (
                        <div className="grid gap-2">
                            <SearchableSelect
                                href={courseOptions}
                                name="course_reference"
                                label="Catalogue course"
                                error={errors.code}
                                hint="Chosen from the catalogue, never typed."
                                onSelect={chosen}
                            />
                            <input type="hidden" name="code" value={code} />
                            {code && (
                                <p className="font-mono text-xs text-ink-600" aria-live="polite">
                                    {`Assigning ${code}`}
                                </p>
                            )}
                        </div>
                    )}
                    <EntryScalars entry={entry} levels={levels} errors={errors} />
                    <RichTextField
                        name="description"
                        label="Description"
                        value={entry?.description ?? ''}
                        required
                        maxLength={10000}
                        error={errors.description}
                    />
                    <RichTextField
                        name="outline"
                        label="Outline"
                        value={entry?.outline ?? ''}
                        required
                        maxLength={32000}
                        error={errors.outline}
                    />
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="submit" size="sm" disabled={processing}>
                            {processing ? 'Saving…' : label}
                        </Button>
                        {onCancelled && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={onCancelled}
                            >
                                Cancel
                            </Button>
                        )}
                        <p role="status" className="text-sm text-ink-600">
                            {recentlySuccessful ? saved : ''}
                        </p>
                    </div>
                </FormFeedback>
            )}
        </Form>
    );
}
