import { FieldError } from '@/components/ui/field/error';
import { useId } from 'react';

type Props = {
    value: string;
    onChange: (value: string) => void;
    error?: string;
};

const answers = ['True', 'False'];

/**
 * The answer key for a true-or-false statement.
 *
 * The two cards are the same treatment the candidate meets in the exam, so what the lecturer picks here is
 * what the candidate sees.
 */
export function TrueFalseAnswer({ value, onChange, error }: Props) {
    const identifiers = useId();
    const errorId = `${identifiers}-error`;

    return (
        <fieldset className="grid min-w-0 gap-2">
            <legend className="text-sm font-medium text-ink-800">
                Which answer is correct?
            </legend>
            <div className="grid gap-2 min-[34rem]:grid-cols-2">
                {answers.map((answer) => (
                    <label
                        key={answer}
                        htmlFor={`${identifiers}-${answer}`}
                        className="flex items-center gap-3 rounded-xl border border-ink-100 p-3 has-checked:border-brand-700 has-checked:bg-brand-50"
                    >
                        <input
                            id={`${identifiers}-${answer}`}
                            type="radio"
                            name="accepted"
                            value={answer}
                            required
                            checked={value === answer}
                            aria-describedby={error ? errorId : undefined}
                            className="accent-brand-700"
                            onChange={() => onChange(answer)}
                        />
                        <span className="text-[13px] font-medium text-ink-800">
                            {answer}
                        </span>
                    </label>
                ))}
            </div>
            <span className="hint">
                The candidate sees only these two words. Nothing else to fill in here.
            </span>
            {error && <FieldError id={errorId}>{error}</FieldError>}
        </fieldset>
    );
}
