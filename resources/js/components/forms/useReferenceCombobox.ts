import { useEffect, useState, type FocusEvent, type KeyboardEvent } from 'react';
import { referenceLookupMessage, type ReferenceOption } from './referenceOptions';
import { useReferenceOptions } from './useReferenceOptions';

export function useReferenceCombobox(
    href: string,
    listId: string,
    initialValue?: string,
    initialLabel?: string,
    onSelect?: (option: ReferenceOption | null) => void,
) {
    const [selection, setSelection] = useState<ReferenceOption | null>(
        initialValue && initialLabel ? { value: initialValue, label: initialLabel, description: null } : null,
    );
    const [query, setQuery] = useState(initialLabel ?? '');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const [touched, setTouched] = useState(false);
    // The chosen label is echoed into the input, and searching for it would only replace a real record with an empty result set.
    const { options, status, tooShort } = useReferenceOptions(href, selection ? '' : query);
    const showList = open && !tooShort;
    const listVisible = showList && options.length > 0;
    const activeIndex = options.length ? Math.min(active, options.length - 1) : -1;
    const typedOnly = !selection && query.trim() !== '';
    // A chosen record echoes its own label into the input, which is not a search the operator can be told came back empty.
    const message = selection
        ? null
        : referenceLookupMessage(status, tooShort, options.length, query)
            ?? (typedOnly && options.length > 0 ? 'Choose a result from the list to set the value.' : null);

    useEffect(() => {
        if (!listVisible || activeIndex < 0) {
            return;
        }
        document.getElementById(`${listId}-option-${activeIndex}`)?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex, listId, listVisible]);

    function changeQuery(next: string): void {
        setQuery(next);
        setSelection(null);
        setOpen(next.trim() !== '');
        setActive(0);
        setTouched(false);
        onSelect?.(null);
    }

    function choose(option: ReferenceOption): void {
        setSelection(option);
        setQuery(option.label);
        setOpen(false);
        setActive(0);
        setTouched(false);
        onSelect?.(option);
    }

    function moveActive(step: number): void {
        if (!options.length) {
            return;
        }
        setActive((current) => (current + step + options.length) % options.length);
    }

    function openWithActive(step: number): void {
        setOpen(true);
        if (showList && options.length) {
            moveActive(step);
        } else {
            setActive(step > 0 ? 0 : Math.max(options.length - 1, 0));
        }
    }

    function handleKeyDown(event: KeyboardEvent<HTMLInputElement>): void {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            openWithActive(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            openWithActive(-1);
        } else if (event.key === 'Enter') {
            if (showList) {
                event.preventDefault();
                if (options[activeIndex]) {
                    choose(options[activeIndex]);
                }

                return;
            }
            if (typedOnly) {
                event.preventDefault();
                setOpen(true);
            }
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    }

    function handleBlur(event: FocusEvent<HTMLDivElement>): void {
        const next = event.relatedTarget as Node | null;
        if (!next || !event.currentTarget.contains(next)) {
            setOpen(false);
            setTouched(true);
        }
    }

    return {
        selection,
        query,
        listVisible,
        activeIndex,
        typedOnly,
        touched,
        message,
        options,
        changeQuery,
        choose,
        openList: () => setOpen(true),
        setActive,
        handleKeyDown,
        handleBlur,
    };
}