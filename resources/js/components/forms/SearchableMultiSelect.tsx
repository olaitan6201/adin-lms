import { useId, useState, type KeyboardEvent } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Icon } from '@/components/icons/Icon';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { ReferenceOptionList } from './ReferenceOptionList';
import type { ReferenceOption } from './referenceOptions';
import { referenceLookupMessage } from './referenceOptions';
import { useReferenceOptions } from './useReferenceOptions';
import { useReferenceResults } from './useReferenceResults';

type Props = {
    href: string;
    label: string;
    hint?: string;
    error?: string;
    /** Records the server already holds for this field, so the chips start filled. */
    initial?: ReferenceOption[];
    /** Reports the chosen records so the owning form can post their ids and name them in its header. */
    onChange?: (chosen: ReferenceOption[]) => void;
};

/**
 * A server-backed picker for a field that holds several records. Results are chosen, never typed, and
 * each chosen record leaves a removable chip; the chosen records are reported to the owner.
 */
export function SearchableMultiSelect({ href, label, hint, error, initial = [], onChange }: Props) {
    const id = useId();
    const listId = `${id}-listbox`;
    const statusId = `${id}-status`;
    const [selected, setSelected] = useState<ReferenceOption[]>(initial);
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const { options, status, tooShort } = useReferenceOptions(href, query);
    const values = selected.map((option) => option.value);
    const listVisible = open && !tooShort && options.length > 0;
    const { watchAnchor, results } = useReferenceResults(listVisible);
    const activeIndex = options.length > 0 ? Math.min(active, options.length - 1) : -1;
    const message = referenceLookupMessage(status, tooShort, options.length, query);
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
            <ul className="flex flex-wrap gap-2" aria-label={`${label} chosen`} hidden={selected.length === 0}>
                {selected.map((option) => (
                    <li
                        key={option.value}
                        className="flex items-center gap-1 rounded-full bg-ink-100 py-1 pr-1 pl-3 text-[13px] text-ink-800"
                    >
                        <span className="break-words">{option.label}</span>
                        <button
                            className="btn btn-ghost btn-sm size-7 shrink-0 p-0"
                            type="button"
                            aria-label={`Remove ${option.label}`}
                            onClick={() => drop(option.value)}
                        >
                            <Icon name="close" className="size-3.5" />
                        </button>
                    </li>
                ))}
            </ul>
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
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(event.target.value.trim() !== '');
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
