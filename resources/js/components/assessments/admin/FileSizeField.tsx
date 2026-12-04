import { useId, useState, type FocusEvent, type KeyboardEvent } from 'react';
import { ChevronDown } from 'lucide-react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

const LIMIT_BYTES = 20971520;
const UNITS = { KB: 1024, MB: 1048576 } as const;
const UNIT_KEYS = ['KB', 'MB'] as const;
type Unit = keyof typeof UNITS;
type Size = { amount: string; unit: Unit };

/** The stored bytes said in the largest unit that divides them exactly. */
function startingSize(bytes: number): Size {
    if (bytes > 0 && bytes % UNITS.MB === 0) {
        return { amount: String(bytes / UNITS.MB), unit: 'MB' };
    }
    if (bytes > 0 && bytes % UNITS.KB === 0) {
        return { amount: String(bytes / UNITS.KB), unit: 'KB' };
    }

    const megabytes = Number((bytes / UNITS.MB).toFixed(2));
    if (megabytes > 0) {
        return { amount: String(megabytes), unit: 'MB' };
    }

    return { amount: String(Number((bytes / UNITS.KB).toFixed(2))), unit: 'KB' };
}

/** A suffixed size input: the amount and its KB/MB unit are one bordered control. */
export function FileSizeField({ maxBytes, error }: { maxBytes: number; error?: string }) {
    const id = useId();
    const listId = `${id}-unit`;
    const [size, setSize] = useState<Size>(() => startingSize(maxBytes));
    const [open, setOpen] = useState(false);
    const amount = Number(size.amount);
    const requested = Number.isFinite(amount) ? Math.round(amount * UNITS[size.unit]) : 0;
    const bytes = Math.min(Math.max(requested, 0), LIMIT_BYTES);
    const describedBy = [`${id}-hint`, error ? `${id}-error` : null].filter(Boolean).join(' ');
    const borderClass = error
        ? 'border-destructive focus-within:ring-destructive/20'
        : 'border-input focus-within:border-ring focus-within:ring-ring/50';

    function changeAmount(value: string) {
        setSize((current) => ({ ...current, amount: value }));
    }

    function chooseUnit(unit: Unit) {
        setSize((current) => ({ ...current, unit }));
        setOpen(false);
    }

    function toggleUnitMenu() {
        setOpen((current) => !current);
    }

    function dismissIfFocusLeft(event: FocusEvent<HTMLDivElement>) {
        if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
            setOpen(false);
        }
    }

    function closeOnEscape(event: KeyboardEvent<HTMLDivElement>) {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    }

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} data-required="true">
                Maximum file size
            </FieldLabel>
            <div
                className={`flex h-9 w-full items-center rounded-md border bg-transparent shadow-xs transition-[color,box-shadow] focus-within:ring-[3px] ${borderClass}`}
            >
                <Input
                    id={id}
                    type="number"
                    min="0"
                    step="any"
                    inputMode="decimal"
                    className="h-full flex-1 rounded-none border-0 bg-transparent pl-3 shadow-none focus-visible:ring-0"
                    value={size.amount}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    onChange={(event) => changeAmount(event.target.value)}
                />
                <div
                    className="relative h-full border-l border-ink-100"
                    onBlur={dismissIfFocusLeft}
                    onKeyDown={closeOnEscape}
                >
                    <button
                        type="button"
                        className="flex h-full items-center gap-1 rounded-r-md bg-transparent px-3 text-sm font-medium text-ink-700 hover:bg-ink-50 focus-visible:bg-ink-50 focus-visible:outline-none"
                        aria-haspopup="listbox"
                        aria-expanded={open}
                        aria-controls={listId}
                        aria-label="File size unit"
                        onClick={toggleUnitMenu}
                    >
                        {size.unit}
                        <ChevronDown aria-hidden="true" size={14} className="text-ink-500" />
                    </button>
                    {open && (
                        <ul
                            id={listId}
                            role="listbox"
                            aria-label="File size unit"
                            className="absolute top-full right-0 z-20 mt-1 w-24 overflow-hidden rounded-md border border-ink-100 bg-white py-1 shadow-lg"
                        >
                            {UNIT_KEYS.map((unit) => (
                                <li key={unit}>
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={unit === size.unit}
                                        className="flex w-full items-center px-3 py-1.5 text-left text-sm text-ink-700 hover:bg-ink-50"
                                        onClick={() => chooseUnit(unit)}
                                    >
                                        {unit}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
            <p className="text-sm text-ink-500" id={`${id}-hint`}>
                Up to 20 MB.
            </p>
            <input type="hidden" name="max_bytes" value={bytes} />
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}
