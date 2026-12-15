import { useRef, useState } from 'react';
import { ValidatedInput } from '@/components/assessments/ValidatedFields';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { publishTimesMax } from '@/types/lecturer/availability';

const TIMES_NOTE = 'Each entry is one sitting. Twelve Tuesday mornings are twelve entries, and every one must still be in the future.';
const ADD_LABEL = 'Add another time';
const REMOVE_LABEL = 'Remove';

type Props = {
    processing: boolean;
    /** `PublishSlotsRequest`'s complaint about the set as a whole, as distinct from one entry's format. */
    timesError?: string;
};

/**
 * The sittings one publish carries. The field names are the nested ones the request validates
 * (`times[0][date]`), so a refused entry returns red on the entry that caused it rather than on the set.
 * Nothing is expanded from a rule here: every date is a date the lecturer chose.
 */
export function TimeEntries({ processing, timesError }: Props) {
    const nextKey = useRef(1);
    const [rows, setRows] = useState<number[]>([0]);
    const atLimit = rows.length >= publishTimesMax;

    function add() {
        if (atLimit) {
            return;
        }

        nextKey.current += 1;
        setRows([...rows, nextKey.current]);
    }

    function remove(key: number) {
        setRows(rows.filter((row) => row !== key));
    }

    return (
        <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
            <legend className="px-1 text-sm font-semibold">Times</legend>
            <p className="text-xs leading-relaxed text-ink-500">{TIMES_NOTE}</p>
            {rows.map((key, index) => (
                <div
                    className="flex flex-wrap items-end gap-3"
                    key={key}
                >
                    <Label className="grid min-w-0 flex-1 gap-1.5 leading-normal">
                        Date
                        <ValidatedInput
                            name={`times[${index}][date]`}
                            required
                            type="date"
                        />
                    </Label>
                    <Label className="grid min-w-0 flex-1 gap-1.5 leading-normal">
                        Start
                        <ValidatedInput
                            name={`times[${index}][start]`}
                            required
                            type="time"
                        />
                    </Label>
                    <button
                        aria-label={`Remove time ${index + 1}`}
                        className="btn btn-sm btn-ghost"
                        disabled={processing || rows.length === 1}
                        onClick={() => remove(key)}
                        type="button"
                    >
                        {REMOVE_LABEL}
                    </button>
                </div>
            ))}
            {timesError !== undefined && (
                <p className="text-sm text-rose-700" role="alert">
                    {timesError}
                </p>
            )}
            <Button
                className="w-fit"
                disabled={processing || atLimit}
                onClick={add}
                size="sm"
                title={atLimit ? `One publish carries at most ${publishTimesMax} times.` : undefined}
                type="button"
                variant="outline"
            >
                {ADD_LABEL}
            </Button>
        </fieldset>
    );
}
