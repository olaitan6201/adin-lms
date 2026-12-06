import { useEffect, useId, useRef, type KeyboardEvent } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { FieldError } from '@/components/ui/field/error';
import { Input } from '@/components/ui/input';
import { useChipList } from './useChipList';

type Props = {
    name: string;
    label: string;
    values: string[];
    onChange: (values: string[]) => void;
    /** Plural, as it is read back in the count and the limit sentences. */
    noun: string;
    addLabel: string;
    emptyNote: string;
    hint?: string;
    error?: string;
    placeholder?: string;
    maximum?: number;
    /** Set to false where the surrounding form posts the values itself, such as inside a dialog. */
    post?: boolean;
    /** Set where the control is opened for writing, such as in a dialog: the input takes the focus. */
    autoFocus?: boolean;
};

/**
 * Values a lecturer types and adds, each kept as a removable chip posted under `name`.
 *
 * Nothing is picked from a list here: the academic staff write the answer themselves, so the control is
 * an input plus an add action rather than a lookup. Enter adds the pending value so the keyboard never
 * leaves the field, and Backspace on an empty input removes the last chip. The values are posted from here
 * unless the caller keeps them somewhere steadier than this control, which is what `post={false}` says.
 */
export function ChipListInput({
    name,
    label,
    values,
    onChange,
    noun,
    addLabel,
    emptyNote,
    hint,
    error,
    placeholder,
    maximum = 10,
    post = true,
    autoFocus = false,
}: Props) {
    const identifiers = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const removeRefs = useRef(new Map<number, HTMLButtonElement>());
    const list = useChipList({ values, onChange, maximum, noun });

    /**
     * Put the caret where the typing happens.
     *
     * A dialog takes focus for itself when it opens, and it picks the first control it can reach — which is
     * a chip's remove button as soon as the list holds anything. This runs after the dialog is up, so the
     * author who opened an answer list to write in it finds the input ready.
     */
    useEffect(() => {
        if (autoFocus) {
            inputRef.current?.focus();
        }
    }, [autoFocus]);

    /**
     * A removal deletes the button the keyboard is on, so the neighbour takes the focus instead.
     *
     * The chips re-render after this handler returns, so the surviving button is focusable on the next
     * frame. With the last chip gone the input is what is left to type into.
     */
    function remove(index: number) {
        list.drop(index);

        const next = index >= values.length - 1 ? index - 1 : index;

        requestAnimationFrame(() => focusRemaining(next));
    }

    function focusRemaining(index: number) {
        const survivor = index >= 0 ? removeRefs.current.get(index) : null;

        (survivor ?? inputRef.current)?.focus();
    }

    function press(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Enter') {
            event.preventDefault();
            list.add();
            return;
        }

        if (event.key === 'Backspace' && list.pending === '' && values.length > 0) {
            event.preventDefault();
            remove(values.length - 1);
        }
    }

    const count = `${values.length} of ${maximum} ${noun}`;

    return (
        <div className="grid min-w-0 gap-2">
            <label
                htmlFor={`${identifiers}-input`}
                className="text-sm font-medium text-ink-800"
            >
                {label}
            </label>
            {hint && <p className="hint">{hint}</p>}
            {values.length === 0 && (
                <p className="text-[13px] text-ink-500">{emptyNote}</p>
            )}
            <ul
                role="list"
                aria-label={label}
                className="flex flex-wrap items-center gap-2"
            >
                {values.map((value, index) => (
                    <li
                        key={`${value}-${index}`}
                        className="chip max-w-full"
                    >
                        <span className="break-words max-w-[16rem]">{value}</span>
                        <button
                            type="button"
                            ref={(node) => shareRef(removeRefs, index, node)}
                            className="btn btn-ghost btn-sm size-8 shrink-0 p-0"
                            aria-label={`Remove ${value}`}
                            onClick={() => remove(index)}
                        >
                            <Icon name="close" className="size-3.5" />
                        </button>
                    </li>
                ))}
            </ul>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    id={`${identifiers}-input`}
                    ref={inputRef}
                    value={list.pending}
                    placeholder={placeholder}
                    onChange={(event) => list.type(event.target.value)}
                    onKeyDown={press}
                    disabled={list.isFull}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${identifiers}-error` : undefined}
                    className="min-w-44 flex-1"
                />
                <Action
                    size="sm"
                    icon="plus"
                    onClick={list.add}
                    disabled={list.pending.trim() === '' || list.isFull}
                    title={list.pending.trim() === '' ? 'Type something first' : undefined}
                >
                    {addLabel}
                </Action>
            </div>
            <p
                className={`hint ${list.status?.tone === 'advisory' ? 'text-amber-800' : ''}`}
                aria-live="polite"
            >
                {list.status?.text ?? count}
            </p>
            {error && (
                <FieldError id={`${identifiers}-error`}>
                    {error}
                </FieldError>
            )}
            {post &&
                values.map((value, index) => (
                    <input
                        key={`${value}-${index}-field`}
                        type="hidden"
                        name={`${name}[]`}
                        value={value}
                    />
                ))}
        </div>
    );
}

/** Keep every remove button addressable so focus survives a removal. */
function shareRef(
    refs: React.RefObject<Map<number, HTMLButtonElement>>,
    index: number,
    node: HTMLButtonElement | null,
): void {
    const held = refs.current;

    if (node === null) {
        held.delete(index);
        return;
    }

    held.set(index, node);
}
