import { NativeSelect, NativeSelectOptGroup, NativeSelectOption } from '@/components/ui/native-select';
import { Label } from '@/components/ui/label';
import { useId } from 'react';
import { Note } from '@/components/ui/feedback/Note';
import { kindChangeNote, kindGroups, kindHints } from './questionCopy';
import type { QuestionKind } from '@/components/assessments/contracts';

type Props = {
    kind: QuestionKind;
    /** The kind the stored question was written as, so a change of kind can be named. */
    storedKind?: QuestionKind;
    change: (kind: QuestionKind) => void;
};

/**
 * The question type picker, the sentence that says what the chosen kind marks, and the warning shown when
 * a stored question is being written as a different kind.
 */
export function QuestionKindSelect({ kind, storedKind, change }: Props) {
    const hintId = useId();
    const writtenAs = storedKind !== undefined && storedKind !== kind ? storedKind : null;

    return (
        <>
            <Label className="grid min-w-0 gap-2 leading-normal">
                Question type
                <NativeSelect
                    name="kind"
                    required
                    value={kind}
                    aria-describedby={hintId}
                    onChange={(event) => change(event.target.value as QuestionKind)}
                >
                    {kindGroups.map((group) => (
                        <NativeSelectOptGroup key={group.heading} label={group.heading}>
                            {group.kinds.map((option) => (
                                <NativeSelectOption key={option.value} value={option.value}>
                                    {option.label}
                                </NativeSelectOption>
                            ))}
                        </NativeSelectOptGroup>
                    ))}
                </NativeSelect>
            </Label>
            <span id={hintId} className="hint">
                {kindHints[kind]}
            </span>
            {writtenAs !== null && <Note amber>{kindChangeNote(writtenAs, kind)}</Note>}
        </>
    );
}
