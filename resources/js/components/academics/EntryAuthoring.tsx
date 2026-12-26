import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EntryForm } from './EntryForm';
import { OutcomeLine } from './OutcomeLine';
import { OutcomeStatementForm } from './OutcomeStatementForm';
import type { Choice } from './RecordForm';
import type { Entry, Outcome } from './catalogueTypes';

type Props = {
    entry: Entry;
    levels: Choice[];
    /** The outcomes already written for this entry, which the row owns. */
    outcomes: Outcome[];
};

/**
 * The authoring controls an entry carries: the editor's own fields, and the outcomes of that course.
 *
 * Nothing here decides whether a write is allowed. Each control is mounted on a door the resource published, and a
 * door the version has outgrown still posts and answers with the refusal the service states.
 */
export function EntryAuthoring({ entry, levels, outcomes }: Props) {
    const [panel, setPanel] = useState<'idle' | 'details' | 'promise'>('idle');
    const [revising, setRevising] = useState<string | null>(null);

    function close() {
        setPanel('idle');
        setRevising(null);
    }

    function writing(id: string) {
        setPanel('idle');
        setRevising(id);
    }

    if (entry.doors.update === null && entry.doors.courseOutcomes === null) {
        return null;
    }

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap gap-2">
                {entry.doors.update && (
                    <Button
                        type="button"
                        size="xs"
                        variant="outline"
                        onClick={() => setPanel('details')}
                    >
                        Revise details
                    </Button>
                )}
                {entry.doors.courseOutcomes && (
                    <Button
                        type="button"
                        size="xs"
                        variant="outline"
                        onClick={() => setPanel('promise')}
                    >
                        Add course outcome
                    </Button>
                )}
            </div>
            {panel === 'details' && entry.doors.update && (
                <EntryForm
                    action={entry.doors.update}
                    method="patch"
                    label="Save entry"
                    saved="Entry saved."
                    levels={levels}
                    entry={entry}
                    onCancelled={close}
                />
            )}
            {panel === 'promise' && entry.doors.courseOutcomes && (
                <OutcomeStatementForm
                    action={entry.doors.courseOutcomes}
                    method="post"
                    label="New course outcome"
                    saved="Course outcome added."
                    onCancelled={close}
                />
            )}
            {outcomes.length > 0 && (
                <ul className="grid gap-2">
                    {outcomes.map((outcome) => (
                        <OutcomeLine
                            key={outcome.id}
                            outcome={outcome}
                            open={revising === outcome.id}
                            saved="Course outcome saved."
                            onRevise={() => writing(outcome.id)}
                            onDone={close}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}
