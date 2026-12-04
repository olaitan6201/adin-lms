import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Input } from '@/components/ui/input';

const SAVE_REASON = 'Entered on the lecturer score sheet.';

type Props = {
    score: string;
    enrolment: string;
    maximum: string;
    value: string;
    student: string;
    item: string;
};

function isEnterable(draft: string, maximum: string): boolean {
    if (!/^\d+(\.\d{1,8})?$/u.test(draft)) {
        return false;
    }

    return Number(draft) <= Number(maximum);
}

/**
 * One score cell: the recorded mark until the lecturer commits a new one, saved on blur or Enter
 * against the assessment score endpoint, which keeps the revision and the author.
 */
export function ScoreCell({ score, enrolment, maximum, value, student, item }: Props) {
    const [draft, setDraft] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const shown = draft ?? value;

    function commit() {
        const next = shown.trim();

        if (draft === null || next === value || !isEnterable(next, maximum)) {
            setDraft(null);

            return;
        }

        router.post(
            score,
            { enrolment, points: next, reason: SAVE_REASON },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['sheet', 'policy', 'history', 'release'],
                onStart: () => {
                    setSaving(true);
                },
                onFinish: () => {
                    setSaving(false);
                },
                onSuccess: () => {
                    setDraft(null);
                },
                onError: () => {
                    setDraft(null);
                },
            },
        );
    }

    return (
        <Input
            className="input tnum h-9 w-16 px-2 py-1 text-right"
            aria-label={`${item} for ${student}`}
            aria-busy={saving}
            inputMode="decimal"
            value={shown}
            onChange={(event) => {
                setDraft(event.target.value);
            }}
            onBlur={commit}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.currentTarget.blur();
                }
            }}
        />
    );
}
