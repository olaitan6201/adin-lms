import { useId } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { postedInstant, type ExamWindowBounds } from './localClock';

type MomentProps = {
    id: string;
    label: string;
    value: string;
    error?: string;
    change: (value: string) => void;
};

function Moment({ id, label, value, error, change }: MomentProps) {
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
    errors?: Record<string, string>;
    /** The draft's window, owned by the drawer so a copied sitting can rewrite it. */
    bounds: ExamWindowBounds;
    onBounds: (bounds: ExamWindowBounds) => void;
};

/**
 * The window a sitting is open, shown on the reader's own clock. The visible fields carry wall times and
 * the hidden fields post ISO instants, which the server converts to its own zone when it saves.
 */
export function ExamWindow({ errors = {}, bounds, onBounds }: Props) {
    const id = useId();

    function openAt(value: string) {
        onBounds({ opens: value, closes: bounds.closes });
    }

    function closeAt(value: string) {
        onBounds({ opens: bounds.opens, closes: value });
    }

    return (
        <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">Examination window</legend>
            <div className="grid gap-3 md:grid-cols-2">
                <Moment
                    id={`${id}-opens`}
                    label="Opens"
                    value={bounds.opens}
                    error={errors.opens_at}
                    change={openAt}
                />
                <Moment
                    id={`${id}-closes`}
                    label="Closes"
                    value={bounds.closes}
                    error={errors.closes_at}
                    change={closeAt}
                />
            </div>
            <input type="hidden" name="opens_at" value={postedInstant(bounds.opens)} />
            <input type="hidden" name="closes_at" value={postedInstant(bounds.closes)} />
        </fieldset>
    );
}
