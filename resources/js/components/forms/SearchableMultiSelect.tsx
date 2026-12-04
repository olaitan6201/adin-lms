import { useId, useState, type KeyboardEvent } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { MultiSelectChips } from './MultiSelectChips';
import { ReferenceOptionList } from './ReferenceOptionList';
import { filterReferenceChoices, referenceLookupMessage } from './referenceOptions';
import type { ReferenceOption } from './referenceOptions';
import { useReferenceOptions } from './useReferenceOptions';
import { useReferenceResults } from './useReferenceResults';

type Props = {
    label: string;
    hint?: string;
    error?: string;
    /** Server-backed lookup; omit it when the page already carries the whole allow-list. */
    href?: string;
    /** A fixed allow-list filtered in the browser, so a short list never waits on the server. */
    choices?: ReferenceOption[];
    /** Records the server already holds for this field, so the chips start filled. */
    initial?: ReferenceOption[];
    /** Reports the chosen records so the owning form can post their ids and name them in its header. */
    onChange?: (chosen: ReferenceOption[]) => void;
    /** Repeat this name once per chosen record so the owning form posts the collection. */
    name?: string;
};

/**
 * A picker for a field that holds several records. Results are chosen, never typed, and each
 * chosen record leaves a removable chip; the owner receives the records or their posted values.
 */
export function SearchableMultiSelect({
    label,
    hint,
    error,
    href,
    choices,
    initial = [],
    onChange,
    name,
}: Props) {
    const id = useId();
    const listId = `${id}-listbox`;
    const statusId = `${id}-status`;
    const [selected, setSelected] = useState<ReferenceOption[]>(initial);
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const lookup = useReferenceOptions(href ?? '', query);
    const local = choices !== undefined;
    const options = choices === undefined ? lookup.options : filterReferenceChoices(choices, query);
    const tooShort = local ? false : lookup.tooShort;
    const values = selected.map((option) => option.value);
    const listVisible = open && !tooShort && options.length > 0;
    const { watchAnchor, results } = useReferenceResults(listVisible);
    const activeIndex = options.length > 0 ? Math.min(active, options.length - 1) : -1;
    const message = local ? null : referenceLookupMessage(lookup.status, tooShort, options.length, query);
    const describedBy = [hint && `${id}-hint`, error && `${id}-error`, message && statusId]
        .filter(Boolean)
        .join(' ');

    function choose(next: ReferenceOption[]) {
        setSelected(next);
        onChange?.(next);
        setQuery('');
        setActive(0);
    }

    function toggle(option: ReferenceOption) {
        choose(
            selected.some((entry) => entry.value === option.value)
                ? selected.filter((entry) => entry.value !== option.value)
                : [...selected, option],
        );
    }

    function drop(value: string) {
        choose(selected.filter((entry) => entry.value !== value));
    }

    function moveActive(step: number) {
        setOpen(true);
        if (options.length === 0) {
            return;
        }
        setActive((current) => (current + step + options.length) % options.length);
    }

    function chooseActive(event: KeyboardEvent<HTMLInputElement>) {
        if (!listVisible || activeIndex < 0) {
            return;
        }
        event.preventDefault();
        toggle(options[activeIndex]);
    }

    function handleKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            moveActive(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            moveActive(-1);
        } else if (event.key === 'Enter') {
            chooseActive(event);
        } else if (event.key === 'Backspace' && query === '' && selected.length > 0) {
            drop(values[values.length - 1]);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    }

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            {hint && (
                <p className="text-sm text-ink-500" id={`${id}-hint`}>
                    {hint}
                </p>
            )}
            <MultiSelectChips label={label} selected={selected} drop={drop} />
            {name !== undefined &&
                selected.map((option) => (
                    <input
                        key={option.value}
                        type="hidden"
                        name={name}
                        value={option.value}
                    />
                ))}
            <div ref={watchAnchor} className="relative" onBlur={() => setOpen(false)}>
                <SearchIcon
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-500"
                />
                <Input
                    id={id}
                    role="combobox"
                    value={query}
                    className="pl-9"
                    autoComplete="off"
                    spellCheck={false}
                    aria-expanded={listVisible}
                    aria-controls={listVisible ? listId : undefined}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        listVisible && activeIndex >= 0 ? `${listId}-option-${activeIndex}` : undefined
                    }
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy || undefined}
                    onFocus={() => {
                        if (local) {
                            setOpen(true);
                        }
                    }}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(local || event.target.value.trim() !== '');
                        setActive(0);
                    }}
                    onKeyDown={handleKeyDown}
                />
            </div>
            {results(
                label,
                <ReferenceOptionList
                    id={listId}
                    label={label}
                    options={options}
                    active={activeIndex}
                    selected={values}
                    onChoose={toggle}
                    onHover={setActive}
                />,
            )}
            {message && (
                <p className="text-sm text-ink-500" id={statusId} aria-live="polite">
                    {message}
                </p>
            )}
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}
