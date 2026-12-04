import { useId } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { ReferenceOptionList } from './ReferenceOptionList';
import type { ReferenceOption } from './referenceOptions';
import { useReferenceCombobox } from './useReferenceCombobox';
import { useReferenceResults } from './useReferenceResults';

type Props = {
    href: string;
    name: string;
    label: string;
    error?: string;
    required?: boolean;
    hint?: string;
    /** A toolbar search: the label stays available to assistive tech and shows as the placeholder. */
    compact?: boolean;
    initialValue?: string;
    initialLabel?: string;
    onSelect?: (option: ReferenceOption | null) => void;
};

export function SearchableSelect({
    href,
    name,
    label,
    error,
    required = false,
    hint,
    compact = false,
    initialValue,
    initialLabel,
    onSelect,
}: Props) {
    const id = useId();
    const listId = `${id}-listbox`;
    const statusId = `${id}-status`;
    const combo = useReferenceCombobox(href, listId, initialValue, initialLabel, onSelect);
    const { watchAnchor, results } = useReferenceResults(combo.listVisible);
    const invalid = Boolean(error) || (combo.typedOnly && combo.touched);
    const describedBy = [
        hint && !compact ? `${id}-hint` : null,
        error && `${id}-error`,
        combo.message && statusId,
    ]
        .filter(Boolean)
        .join(' ');

    const control = (
        <div
            ref={watchAnchor}
            className={compact ? 'relative w-full max-w-64 shrink-0' : 'relative'}
            onBlur={combo.handleBlur}
        >
            <SearchIcon
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-500"
            />
            <input
                type="hidden"
                name={name}
                value={combo.selection?.value ?? ''}
                readOnly
            />
            <Input
                id={id}
                role="combobox"
                value={combo.query}
                placeholder={compact ? label : undefined}
                className="pl-9"
                autoComplete="off"
                spellCheck={false}
                required={required}
                aria-required={required}
                aria-expanded={combo.listVisible}
                aria-controls={combo.listVisible ? listId : undefined}
                aria-autocomplete="list"
                aria-activedescendant={
                    combo.listVisible && combo.activeIndex >= 0
                        ? `${listId}-option-${combo.activeIndex}`
                        : undefined
                }
                aria-invalid={invalid ? true : undefined}
                aria-describedby={describedBy || undefined}
                onChange={(event) => combo.changeQuery(event.target.value)}
                onFocus={() => {
                    if (combo.typedOnly) {
                        combo.openList();
                    }
                }}
                onKeyDown={combo.handleKeyDown}
            />
            {results(
                label,
                <ReferenceOptionList
                    id={listId}
                    label={label}
                    options={combo.options}
                    active={combo.activeIndex}
                    onChoose={combo.choose}
                    onHover={combo.setActive}
                />,
            )}
        </div>
    );

    if (compact) {
        return (
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <FieldLabel htmlFor={id} className="sr-only">
                    {label}
                </FieldLabel>
                {control}
                {combo.message && (
                    <p className="text-xs text-ink-500" id={statusId} aria-live="polite">
                        {combo.message}
                    </p>
                )}
            </div>
        );
    }

    return (
        <Field data-invalid={invalid ? true : undefined}>
            <FieldLabel
                htmlFor={id}
                data-required={required ? 'true' : undefined}
            >
                {label}
            </FieldLabel>
            {hint && (
                <p className="text-sm text-ink-500" id={`${id}-hint`}>
                    {hint}
                </p>
            )}
            {control}
            {combo.message && (
                <p className="text-sm text-ink-500" id={statusId} aria-live="polite">
                    {combo.message}
                </p>
            )}
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}