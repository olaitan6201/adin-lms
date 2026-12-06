import { useState } from 'react';

export type ChipStatus = {
    tone: 'status' | 'advisory';
    text: string;
};

type Settings = {
    values: string[];
    onChange: (values: string[]) => void;
    maximum: number;
    noun: string;
};

/** Collapse the spaces a person may paste in without changing what the value says. */
function normalise(value: string): string {
    return value.trim().replace(/\s+/g, ' ');
}

function sameValue(one: string, other: string): boolean {
    return one.toLowerCase() === other.toLowerCase();
}

/**
 * The rules every typed list on this form shares: normalise, refuse a repeat, refuse to overflow.
 *
 * `values` stays the committed record of the field owner, so switching question kind cannot strand
 * a list; only this hook's pending text is local.
 */
export function useChipList({ values, onChange, maximum, noun }: Settings) {
    const [pending, setPending] = useState('');
    const [status, setStatus] = useState<ChipStatus | null>(null);
    const isFull = values.length >= maximum;

    function add() {
        const value = normalise(pending);

        if (value === '') {
            return;
        }

        if (isFull) {
            setStatus({ tone: 'advisory', text: `You can add up to ${maximum} ${noun}. Remove one to add another.` });
            return;
        }

        const repeat = values.find((held) => sameValue(held, value));

        if (repeat !== undefined) {
            setStatus({ tone: 'advisory', text: `You have already added “${repeat}”.` });
            return;
        }

        onChange([...values, value]);
        setPending('');
        setStatus({ tone: 'status', text: `Added “${value}”.` });
    }

    function drop(index: number) {
        const value = values[index];

        onChange(values.filter((_held, position) => position !== index));
        setStatus({ tone: 'status', text: `Removed “${value}”.` });
    }

    function type(value: string) {
        setPending(value);

        if (status?.tone === 'advisory') {
            setStatus(null);
        }
    }

    return { pending, type, status, isFull, add, drop, normalise };
}
