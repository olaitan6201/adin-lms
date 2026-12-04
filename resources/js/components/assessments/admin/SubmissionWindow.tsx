import { useId, useState } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';

function twoDigits(value: number): string {
    return String(value).padStart(2, '0');
}

/** The stored instant on the browser's own clock, as a datetime-local value. */
function localValue(instant: string): string {
    const date = new Date(instant);
    if (instant === '' || Number.isNaN(date.getTime())) {
        return '';
    }

    const day = `${date.getFullYear()}-${twoDigits(date.getMonth() + 1)}-${twoDigits(date.getDate())}`;
    const time = `${twoDigits(date.getHours())}:${twoDigits(date.getMinutes())}`;

    return `${day}T${time}`;
}

/** The entered wall time read in the browser's zone, as the instant the form posts. */
function postedInstant(local: string): string {
    const date = new Date(local);
    if (local === '' || Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toISOString();
}

type TimeInputProps = {
    id: string;
    label: string;
    value: string;
    error?: string;
    change: (value: string) => void;
};

function TimeInput({ id, label, value, error, change }: TimeInputProps) {
    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} data-required="true">
                {label}
            </FieldLabel>
            <Input
                id={id}
                type="datetime-local"
                value={value}
                required
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                onChange={(event) => change(event.target.value)}
            />
            <FieldError id={`${id}-error`} role={undefined}>
                {error}
            </FieldError>
        </Field>
    );
}

type Props = {
    opensAt: string;
    dueAt: string;
    closesAt: string;
    errors: Record<string, string>;
};

/**
 * The submission window on the reader's own clock. The visible inputs stay local state and the
 * form posts ISO instants, which the server converts to its own timezone when saving.
 */
export function SubmissionWindow({ opensAt, dueAt, closesAt, errors }: Props) {
    const id = useId();
    const [opens, setOpens] = useState(() => localValue(opensAt));
    const [due, setDue] = useState(() => localValue(dueAt));
    const [closes, setCloses] = useState(() => localValue(closesAt));

    return (
        <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">Submission window</legend>
            <div className="grid gap-3 md:grid-cols-3">
                <TimeInput
                    id={`${id}-opens`}
                    label="Opens"
                    value={opens}
                    error={errors.opens_at}
                    change={setOpens}
                />
                <TimeInput
                    id={`${id}-due`}
                    label="Due"
                    value={due}
                    error={errors.due_at}
                    change={setDue}
                />
                <TimeInput
                    id={`${id}-closes`}
                    label="Closes"
                    value={closes}
                    error={errors.closes_at}
                    change={setCloses}
                />
            </div>
            <input type="hidden" name="opens_at" value={postedInstant(opens)} />
            <input type="hidden" name="due_at" value={postedInstant(due)} />
            <input type="hidden" name="closes_at" value={postedInstant(closes)} />
        </fieldset>
    );
}
