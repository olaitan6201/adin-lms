import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Input } from '@/components/ui/input';
import type { MatchingPair } from '@/components/assessments/contracts';

type Props = {
    pairs: MatchingPair[];
    onChange: (pairs: MatchingPair[]) => void;
    error?: string;
};

export const minimumMatchingPairs = 2;
export const maximumMatchingPairs = 20;

function blankPair(): MatchingPair {
    return { left: '', right: '' };
}

/**
 * The matching table: one row is one pair, and the pair itself is the accepted answer.
 *
 * Nothing is typed in `left => right` form. A row is two boxes, and the candidate is shown the left
 * column with the right column shuffled.
 */
export function MatchingEditor({ pairs, onChange, error }: Props) {
    function edit(index: number, side: keyof MatchingPair, value: string) {
        onChange(
            pairs.map((pair, position) =>
                position === index ? { ...pair, [side]: value } : pair,
            ),
        );
    }

    function add() {
        onChange([...pairs, blankPair()]);
    }

    function drop(index: number) {
        onChange(pairs.filter((_, position) => position !== index));
    }

    return (
        <div className="grid min-w-0 gap-3 rounded-lg border border-ink-200 p-4">
            <div className="grid min-w-0 gap-1">
                <span className="label">Matching pairs</span>
                <span className="hint">
                    Fill one row for each pair. The candidate sees the left column with the right column
                    shuffled, so write both sides in the same row and the pair is marked correct on its
                    own. Between {minimumMatchingPairs} and {maximumMatchingPairs} rows.
                </span>
            </div>
            <ul className="grid min-w-0 gap-2">
                {pairs.map((pair, index) => (
                    <li key={index} className="flex flex-wrap items-center gap-2">
                        <span className="tnum w-5 text-[13px] font-semibold text-ink-500">
                            {index + 1}
                        </span>
                        <Input
                            name={`matching[${index}][left]`}
                            required
                            value={pair.left}
                            maxLength={191}
                            aria-label={`Pair ${index + 1} item`}
                            placeholder="The item the candidate reads"
                            className="min-w-40 flex-1"
                            onChange={(event) => edit(index, 'left', event.target.value)}
                        />
                        <Input
                            name={`matching[${index}][right]`}
                            required
                            value={pair.right}
                            maxLength={191}
                            aria-label={`Pair ${index + 1} match`}
                            placeholder="Its correct match"
                            className="min-w-40 flex-1"
                            onChange={(event) => edit(index, 'right', event.target.value)}
                        />
                        <button
                            type="button"
                            className="btn btn-ghost btn-sm size-8 shrink-0 p-0"
                            aria-label={`Remove pair ${index + 1}`}
                            disabled={pairs.length <= minimumMatchingPairs}
                            onClick={() => drop(index)}
                        >
                            <Icon name="close" className="size-3.5" />
                        </button>
                    </li>
                ))}
            </ul>
            <Action
                size="sm"
                icon="plus"
                variant="outline"
                disabled={pairs.length >= maximumMatchingPairs}
                onClick={add}
            >
                Add pair
            </Action>
            {error && (
                <p role="alert" className="text-xs text-rose-700">
                    {error}
                </p>
            )}
        </div>
    );
}
