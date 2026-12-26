import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EntryForm } from './EntryForm';
import type { Choice } from './RecordForm';
import type { Authoring } from './catalogueTypes';

/**
 * Assigns a catalogue course to the version, which is the only way an entry comes into existence.
 *
 * The form stays open after a save so an editor working through a programme can keep assigning, and closes back to
 * a single control when the desk is simply being read.
 */
export function CatalogueAssignment({ authoring, levels }: {
    authoring: Authoring;
    levels: Choice[];
}) {
    const [open, setOpen] = useState(false);

    if (authoring.entries === null || authoring.courseOptions === null) {
        return null;
    }

    function closing() {
        setOpen(false);
    }

    return (
        <div className="grid gap-3">
            {!open && (
                <div>
                    <Button type="button" size="sm" onClick={() => setOpen(true)}>
                        Assign a course
                    </Button>
                </div>
            )}
            {open && (
                <EntryForm
                    action={authoring.entries}
                    method="post"
                    label="Assign course"
                    saved="Course assigned to this version."
                    levels={levels}
                    courseOptions={authoring.courseOptions}
                    onCancelled={closing}
                />
            )}
        </div>
    );
}
