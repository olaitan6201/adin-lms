import { useId, type RefObject } from 'react';
import { FieldError } from '@/components/ui/field/error';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { minimumOptions } from './optionsRules';

type Props = {
    choices: string[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
    selectRef?: RefObject<HTMLSelectElement | null>;
};

/**
 * The correct answer, picked from the options already added rather than typed out again.
 *
 * Submitting the option text itself means the answer cannot be spelled wrong, and the select only offers
 * what the options list holds — so removing an option takes its answer with it.
 */
export function AnswerChoiceSelect({ choices, value, onChange, error, selectRef }: Props) {
    const identifiers = useId();
    const hintId = `${identifiers}-hint`;
    const errorId = `${identifiers}-error`;
    const ready = choices.length >= minimumOptions;

    return (
        <div className="grid min-w-0 gap-2">
            <label
                htmlFor={`${identifiers}-select`}
                className="text-sm font-medium text-ink-800"
            >
                Correct answer
            </label>
            <NativeSelect
                id={`${identifiers}-select`}
                ref={selectRef}
                name="accepted"
                required
                value={value}
                disabled={!ready}
                aria-describedby={error ? `${hintId} ${errorId}` : hintId}
                aria-invalid={error ? true : undefined}
                onChange={(event) => onChange(event.target.value)}
            >
                <NativeSelectOption value="">
                    {ready ? 'Choose the correct answer' : 'Add two options first'}
                </NativeSelectOption>
                {choices.map((choice) => (
                    <NativeSelectOption
                        key={choice}
                        value={choice}
                    >
                        {choice}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
            <span id={hintId} className="hint">
                Only the options you have added appear here.
            </span>
            {error && <FieldError id={errorId}>{error}</FieldError>}
        </div>
    );
}
