import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { OutcomeLine } from './OutcomeLine';
import { OutcomeStatementForm } from './OutcomeStatementForm';
import type { Authoring, Outcome } from './catalogueTypes';

/**
 * The programme promises of a version, added and revised by the curriculum editor.
 *
 * A promise is the programme-level outcome a course outcome is later mapped onto, so the list is kept next to the
 * mapping desk rather than behind another screen.
 */
export function ProgrammePromises({ outcomes, authoring }: {
    outcomes: Outcome[];
    authoring: Authoring;
}) {
    const [panel, setPanel] = useState<'idle' | 'add'>('idle');
    const [revising, setRevising] = useState<string | null>(null);

    function close() {
        setPanel('idle');
        setRevising(null);
    }

    return (
        <div className="grid gap-3">
            {authoring.programmeOutcomes !== null && panel !== 'add' && (
                <div>
                    <Button type="button" size="sm" onClick={() => setPanel('add')}>
                        Add programme promise
                    </Button>
                </div>
            )}
            {authoring.programmeOutcomes !== null && panel === 'add' && (
                <OutcomeStatementForm
                    action={authoring.programmeOutcomes}
                    method="post"
                    label="New programme promise"
                    saved="Programme promise added."
                    onCancelled={close}
                />
            )}
            {outcomes.length === 0 && <p>No programme promises yet.</p>}
            {outcomes.length > 0 && (
                <ul className="grid gap-2">
                    {outcomes.map((outcome, index) => (
                        <OutcomeLine
                            key={outcome.id}
                            outcome={outcome}
                            saved={`PO${index + 1} saved.`}
                            open={revising === outcome.id}
                            onRevise={() => {
                                setPanel('idle');
                                setRevising(outcome.id);
                            }}
                            onDone={close}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}
