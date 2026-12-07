import { useState } from 'react';
import { ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { Label } from '@/components/ui/label';
import { RubricEditor, type RubricCriteria } from './RubricEditor';

/**
 * The marking guide and its criteria, posted in the shape the assignment settings write accepts: `rubric`
 * for the guide text and `criteria[i][levels][j][...]` for the scored rows. Only an assignment item is
 * marked against criteria, and only the settings write for an item that has none yet records them, so
 * this section belongs on that form and nowhere else.
 */
export function RubricSection({ maximum }: { maximum: string }) {
    const [criteria, setCriteria] = useState<RubricCriteria>([]);

    return (
        <div className="grid min-w-0 gap-3">
            <Label className="grid min-w-0 gap-2 leading-normal">
                Marking guide
                <ValidatedTextarea
                    name="rubric"
                    placeholder="What the marker should weigh before the criteria are scored."
                />
            </Label>
            <RubricEditor
                criteria={criteria}
                maximum={maximum}
                onChange={setCriteria}
            />
        </div>
    );
}
