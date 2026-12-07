import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { questionKindLabels } from '@/types/assessments/cbtDesk';
import type { PaperRow } from './usePaperRows';

type RowProps = {
    row: PaperRow;
    /** The paper position this row posts, which is also how it is read out. */
    index: number;
    error?: string;
    mark: (question: string, points: string) => void;
    remove: (question: string) => void;
};

/** The mark one question carries, posted next to the question it belongs to. */
function MarkRow({ row, index, error, mark, remove }: RowProps) {
    const id = useId();
    const promptId = `${id}-prompt`;
    const ordinal = index + 1;

    return (
        <li className="grid min-w-0 gap-2 rounded-lg border border-ink-100 p-3">
            <div className="flex items-start justify-between gap-3">
                <span className="grid min-w-0 gap-0.5">
                    <span
                        id={promptId}
                        className="text-[13px] leading-snug break-words text-ink-800"
                    >
                        {ordinal}. {row.prompt}
                    </span>
                    <span className="text-xs text-ink-500">
                        {questionKindLabels[row.kind] ?? row.kind} · {row.bank}
                    </span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => remove(row.question)}
                >
                    Remove
                </Button>
            </div>
            <input
                type="hidden"
                name={`paper[${index}][question]`}
                value={row.question}
            />
            <Label
                htmlFor={id}
                className="flex flex-wrap items-center gap-2 leading-normal"
            >
                Marks for question {ordinal}
                <Input
                    id={id}
                    type="number"
                    className="w-28"
                    min="0.01"
                    max="1000"
                    step="0.01"
                    inputMode="decimal"
                    required
                    value={row.points}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : promptId}
                    onChange={(event) => mark(row.question, event.target.value)}
                />
            </Label>
            {error && (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="text-sm text-destructive"
                >
                    {error}
                </p>
            )}
        </li>
    );
}

type Props = {
    /** The paper in the order its questions are posted. */
    rows: PaperRow[];
    errors: Record<string, string>;
    mark: (question: string, points: string) => void;
    remove: (question: string) => void;
};

/** The questions the lecturer picked for this paper, each with the mark it carries. */
export function PaperMarks({ rows, errors, mark, remove }: Props) {
    if (rows.length === 0) {
        return (
            <p role="status" className="text-sm text-ink-500">
                No question is on the paper yet. Add one above and say what it carries.
            </p>
        );
    }

    return (
        <ol className="grid min-w-0 gap-2">
            {rows.map((row, index) => (
                <MarkRow
                    key={row.question}
                    row={row}
                    index={index}
                    error={errors[`paper.${index}.points`] ?? errors[`paper.${index}.question`]}
                    mark={mark}
                    remove={remove}
                />
            ))}
        </ol>
    );
}
