import { useId, useState, type FocusEvent, type KeyboardEvent } from 'react';
import { ChevronDown } from 'lucide-react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

const LIMIT_SECONDS = 86400;
const UNITS = { min: 60, hour: 3600 } as const;
const UNIT_KEYS = ['min', 'hour'] as const;
const UNIT_LABELS: Record<keyof typeof UNITS, string> = { min: 'Minutes', hour: 'Hours' };
type Unit = keyof typeof UNITS;
type Length = { amount: string; unit: Unit };

/** The stored seconds said in the unit that names them most plainly. */
function startingLength(seconds: number): Length {
    if (seconds > 0 && seconds % UNITS.hour === 0) {
        return { amount: String(seconds / UNITS.hour), unit: 'hour' };
    }

    if (seconds > 0 && seconds % UNITS.min === 0) {
        return { amount: String(seconds / UNITS.min), unit: 'min' };
    }

    return { amount: String(Math.round(seconds / UNITS.min)), unit: 'min' };
}

type Props = {
    seconds: number;
    error?: string;
};

/**
 * A suffixed length input: the amount and its minutes/hours unit are one bordered control, and the
 * form posts `duration_seconds`. Matching the assignment desk's file-size control keeps the two
 * desks readable the same way.
 */
export function DurationField({ seconds, error }: Props) {
    const id = useId();
    const listId = `${id}-unit`;
    const [length, setLength] = useState<Length>(() => startingLength(seconds));
    const [open, setOpen] = useState(false);
    const amount = Number(length.amount);
    const requested = Number.isFinite(amount) ? Math.round(amount * UNITS[length.unit]) : 0;
    const posted = Math.min(Math.max(requested, 0), LIMIT_SECONDS);
    const describedBy = [`${id}-hint`, error ? `${id}-error` : null].filter(Boolean).join(' ');
    const borderClass = error
        ? 'border-destructive focus-within:ring-destructive/20'
        : 'border-input focus-within:border-ring focus-within:ring-ring/50';

    function changeAmount(value: string) {
        setLength((current) => ({ ...current, amount: value }));
    }

    function chooseUnit(unit: Unit) {
        setLength((current) => ({ ...current, unit }));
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
                Duration
            </FieldLabel>
            <div
                className={`flex h-9 w-full items-center rounded-md border bg-transparent shadow-xs transition-[color,box-shadow] focus-within:ring-[3px] ${borderClass}`}
            >
                <Input
                    id={id}
                    type="number"
                    min="1"
                    max={String(LIMIT_SECONDS / UNITS[length.unit])}
                    step="1"
                    inputMode="numeric"
                    className="h-full flex-1 rounded-none border-0 bg-transparent pl-3 shadow-none focus-visible:ring-0"
                    value={length.amount}
                    required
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
                        aria-label="Duration unit"
                        onClick={toggleUnitMenu}
                    >
                        {UNIT_LABELS[length.unit]}
                        <ChevronDown aria-hidden="true" size={14} className="text-ink-500" />
                    </button>
                    {open && (
                        <ul
                            id={listId}
                            role="listbox"
                            aria-label="Duration unit"
                            className="absolute top-full right-0 z-20 mt-1 w-28 overflow-hidden rounded-md border border-ink-100 bg-white py-1 shadow-lg"
                        >
                            {UNIT_KEYS.map((unit) => (
                                <li key={unit}>
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={unit === length.unit}
                                        className="flex w-full items-center px-3 py-1.5 text-left text-sm text-ink-700 hover:bg-ink-50"
                                        onClick={() => chooseUnit(unit)}
                                    >
                                        {UNIT_LABELS[unit]}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
            <p className="text-sm text-ink-500" id={`${id}-hint`}>
                A candidate has this long from the moment they start, up to 24 hours.
            </p>
            <input type="hidden" name="duration_seconds" value={posted} />
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}
