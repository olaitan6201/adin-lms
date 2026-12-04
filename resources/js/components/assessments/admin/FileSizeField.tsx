import { useId, useState } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';

const LIMIT_BYTES = 20971520;
const UNITS = { KB: 1024, MB: 1048576 } as const;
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

/** An amount with a KB/MB suffix, said as one line and posted as the clamped byte count. */
export function FileSizeField({ maxBytes, error }: { maxBytes: number; error?: string }) {
    const id = useId();
    const [size, setSize] = useState<Size>(() => startingSize(maxBytes));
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

    function changeUnit(value: string) {
        setSize((current) => ({ ...current, unit: value === 'KB' ? 'KB' : 'MB' }));
    }

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} data-required="true">
                Maximum file size
            </FieldLabel>
            <div
                className={`flex h-9 w-full items-center rounded-md border bg-transparent pl-1 shadow-xs transition-[color,box-shadow] focus-within:ring-[3px] ${borderClass}`}
            >
                <Input
                    id={id}
                    type="number"
                    min="0"
                    step="any"
                    inputMode="decimal"
                    className="h-full flex-1 rounded-none border-0 bg-transparent shadow-none focus-visible:ring-0"
                    value={size.amount}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    onChange={(event) => changeAmount(event.target.value)}
                />
                <span aria-hidden="true" className="h-5 w-px bg-ink-100" />
                <NativeSelect
                    aria-label="File size unit"
                    className="h-full rounded-none border-0 bg-transparent shadow-none focus-visible:ring-0 dark:bg-transparent"
                    value={size.unit}
                    onChange={(event) => changeUnit(event.target.value)}
                >
                    <NativeSelectOption value="KB">KB</NativeSelectOption>
                    <NativeSelectOption value="MB">MB</NativeSelectOption>
                </NativeSelect>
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
