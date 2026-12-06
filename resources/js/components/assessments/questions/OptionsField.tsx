import { type KeyboardEvent } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { FieldError } from '@/components/ui/field/error';
import { Input } from '@/components/ui/input';
import { Note } from '@/components/ui/feedback/Note';
import { AnswerChoiceSelect } from './AnswerChoiceSelect';
import { maximumOptions } from './optionsRules';
import { OrdinalDisc } from './OrdinalDisc';
import { useChipList } from './useChipList';

type Props = {
    choices: string[];
    accepted: string;
    onChoices: (values: string[]) => void;
    onAccepted: (value: string) => void;
    removedCorrect: boolean;
    error?: string;
    acceptedError?: string;
};

/**
 * The options for a multiple-choice question, in the order the candidate will see them.
 *
 * Each row is numbered, and the tick on a row is the same value as the "Correct answer" select below it,
 * so a lecturer can point at the right option without hunting for it in a list.
 */
export function OptionsField({
    choices,
    accepted,
    onChoices,
    onAccepted,
    removedCorrect,
    error,
    acceptedError,
}: Props) {
    const list = useChipList({
        values: choices,
        onChange: onChoices,
        maximum: maximumOptions,
        noun: 'option',
    });

    function press(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        list.add();
    }

    return (
        <div className="grid min-w-0 gap-2">
            <span className="text-sm font-medium text-ink-800">Options</span>
            <p className="hint">
                Write each possible answer, including the right one. The candidate sees them in the order
                you add them. To change an option, remove it and add it again.
            </p>
            {choices.length === 0 && (
                <p className="text-[13px] text-ink-500">
                    No options yet. Type an option and press Add.
                </p>
            )}
            <ol className="grid gap-2">
                {choices.map((choice, index) => (
                    <li
                        key={`${choice}-${index}`}
                        className={`flex flex-wrap items-center gap-2 rounded-lg border px-2 py-1.5 ${
                            choice === accepted
                                ? 'border-brand-300 bg-brand-50'
                                : 'border-ink-100'
                        }`}
                    >
                        <OrdinalDisc position={index + 1} />
                        <span className="min-w-0 flex-1 break-words text-[13px] text-ink-800">
                            {choice}
                        </span>
                        <button
                            type="button"
                            aria-pressed={choice === accepted}
                            aria-label={`Mark “${choice}” as the correct answer`}
                            className={`btn btn-ghost btn-sm size-8 shrink-0 p-0 ${
                                choice === accepted ? 'text-brand-700' : 'text-ink-400'
                            }`}
                            onClick={() => onAccepted(choice)}
                        >
                            <Icon name="check" className="size-4" />
                        </button>
                        <button
                            type="button"
                            className="btn btn-ghost btn-sm size-8 shrink-0 p-0"
                            aria-label={`Remove ${choice}`}
                            onClick={() => list.drop(index)}
                        >
                            <Icon name="close" className="size-3.5" />
                        </button>
                    </li>
                ))}
            </ol>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    value={list.pending}
                    onChange={(event) => list.type(event.target.value)}
                    onKeyDown={press}
                    disabled={list.isFull}
                    aria-label="New option"
                    aria-invalid={error ? true : undefined}
                    className="min-w-44 flex-1"
                />
                <Action
                    size="sm"
                    icon="plus"
                    onClick={list.add}
                    disabled={list.pending.trim() === '' || list.isFull}
                    title={list.pending.trim() === '' ? 'Type something first' : undefined}
                >
                    Add an option
                </Action>
            </div>
            <p
                className={`hint ${list.status?.tone === 'advisory' ? 'text-amber-800' : ''}`}
                aria-live="polite"
            >
                {list.status?.text ?? `${choices.length} of ${maximumOptions} options`}
            </p>
            {error && <FieldError>{error}</FieldError>}
            <AnswerChoiceSelect
                choices={choices}
                value={accepted}
                onChange={onAccepted}
                error={acceptedError}
            />
            {choices.map((choice, index) => (
                <input
                    key={`${choice}-${index}-field`}
                    type="hidden"
                    name="options[]"
                    value={choice}
                />
            ))}
            {removedCorrect && (
                <Note tone="amber">
                    You removed the option marked as correct. Choose the correct answer again.
                </Note>
            )}
        </div>
    );
}
