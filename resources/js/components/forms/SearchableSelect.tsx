import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { ReferenceOptionList } from './ReferenceOptionList';
import { listPosition, type Position } from './referenceListPosition';
import type { ReferenceOption } from './referenceOptions';
import { useReferenceCombobox } from './useReferenceCombobox';

type Props = {
    href: string;
    name: string;
    label: string;
    error?: string;
    required?: boolean;
    hint?: string;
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
    initialValue,
    initialLabel,
    onSelect,
}: Props) {
    const id = useId();
    const listId = `${id}-listbox`;
    const statusId = `${id}-status`;
    const anchor = useRef<HTMLDivElement>(null);
    const [position, setPosition] = useState<Position | null>(null);
    const [layer, setLayer] = useState<HTMLElement | null>(null);
    const combo = useReferenceCombobox(href, listId, initialValue, initialLabel, onSelect);
    const invalid = Boolean(error) || (combo.typedOnly && combo.touched);
    const describedBy = [hint && `${id}-hint`, error && `${id}-error`, combo.message && statusId]
        .filter(Boolean)
        .join(' ');

    function watchAnchor(node: HTMLDivElement | null) {
        anchor.current = node;
        if (node === null) {
            return;
        }
        // A modal dialog paints in the top layer, so its results must portal into the dialog to stay clickable.
        setLayer(node.closest('dialog'));
    }

    useEffect(() => {
        if (!combo.listVisible) {
            return;
        }
        const place = () => {
            if (anchor.current) {
                setPosition(listPosition(anchor.current));
            }
        };
        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);

        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [combo.listVisible]);

    return (
        <Field data-invalid={invalid ? true : undefined}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            {hint && (
                <p className="text-sm text-ink-500" id={`${id}-hint`}>
                    {hint}
                </p>
            )}
            <div ref={watchAnchor} className="relative" onBlur={combo.handleBlur}>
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
            </div>
            {combo.listVisible && position && createPortal(
                <div
                    role="region"
                    aria-label={`${label} search results`}
                    data-flipped={position.flipped ? 'true' : undefined}
                    style={{
                        position: 'fixed',
                        top: position.top,
                        bottom: position.bottom,
                        left: position.left,
                        width: position.width,
                        zIndex: 60,
                    }}
                    onMouseDown={(event) => event.preventDefault()}
                >
                    <ReferenceOptionList
                        id={listId}
                        label={label}
                        options={combo.options}
                        active={combo.activeIndex}
                        onChoose={combo.choose}
                        onHover={combo.setActive}
                    />
                </div>,
                layer ?? document.body,
            )}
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