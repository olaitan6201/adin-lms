import { Button } from '@/components/ui/button';
import { Note } from '@/components/ui/feedback/Note';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { ChoiceStatus } from './useCbtChoices';

type Props = {
    /** The chosen offering's unscheduled examination items, read from the item lookup. */
    choices: ReferenceOption[];
    status: ChoiceStatus;
    /** The item carried in the form, so a new offering always clears it. */
    value: string;
    error?: string;
    change: (value: string) => void;
    retry: () => void;
};

/**
 * The item step of the cascade: only the examination items of the chosen course that no sitting has
 * taken yet, so the list is short enough to read in one pass and needs no search box.
 */
export function ItemSelect({ choices, status, value, error, change, retry }: Props) {
    if (status === 'loading') {
        return (
            <p role="status" className="text-sm text-ink-500">
                Loading this course's examination items…
            </p>
        );
    }

    if (status === 'failed') {
        return (
            <div className="grid gap-2">
                <p role="alert" className="text-sm text-ink-700">
                    The examination items of this course could not be loaded.
                </p>
                <Button type="button" variant="outline" onClick={retry}>
                    Try again
                </Button>
            </div>
        );
    }

    if (choices.length === 0) {
        return (
            <Note amber>
                This course has no examination item waiting to be scheduled. Either every exam item of the
                course already has a sitting, or its gradebook holds none for the term.
            </Note>
        );
    }

    return (
        <Label className="grid min-w-0 gap-1.5 leading-normal">
            Assessment item
            <NativeSelect
                name="item"
                value={value}
                required
                aria-invalid={error ? true : undefined}
                onChange={(event) => change(event.target.value)}
            >
                <NativeSelectOption value="">Choose an item</NativeSelectOption>
                {choices.map((choice) => (
                    <NativeSelectOption key={choice.value} value={choice.value}>
                        {choice.description ? `${choice.label} · ${choice.description}` : choice.label}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </Label>
    );
}
