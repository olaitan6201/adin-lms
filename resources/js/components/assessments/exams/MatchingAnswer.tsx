import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { PromptText } from '../questions/PromptText';
import type { AnswerValue, Question } from './useAnswerAutosave';

type Props = {
    question: Question;
    value: AnswerValue;
    active: boolean;
    onEdit: (next: Record<string, string>) => void;
};

/**
 * A matching question as the candidate answers it.
 *
 * Each left item picks one right item, and a right item already used is retired from the other rows
 * so the answer cannot be drawn twice. The pairs are saved under the left item ids.
 */
export function MatchingAnswer({ question: q, value, active, onEdit }: Props) {
    const sides = q.matching;
    const chosen = typeof value === 'object' ? value : {};

    function match(left: string, right: string) {
        const next = { ...chosen };

        if (right === '') {
            delete next[left];
        } else {
            Object.keys(next).forEach((key) => {
                if (key !== left && next[key] === right) {
                    delete next[key];
                }
            });
            next[left] = right;
        }

        onEdit(next);
    }

    if (sides === undefined) {
        return null;
    }

    return (
        <fieldset className="grid min-w-0 gap-4 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">
                <PromptText text={q.prompt} />
            </legend>
            {sides.left.map((item) => (
                <Label className="grid min-w-0 gap-2 leading-normal" key={item.id}>
                    {item.label}
                    <NativeSelect
                        disabled={!active}
                        value={chosen[item.id] ?? ''}
                        onChange={(event) => match(item.id, event.target.value)}
                    >
                        <NativeSelectOption value="">Select a match</NativeSelectOption>
                        {sides.right.map((right) => (
                            <NativeSelectOption
                                key={right.id}
                                value={right.id}
                                disabled={Object.entries(chosen).some(
                                    ([left, selected]) => left !== item.id && selected === right.id,
                                )}
                            >
                                {right.label}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
            ))}
        </fieldset>
    );
}
