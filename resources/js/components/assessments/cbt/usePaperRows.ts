import { useCallback, useState } from 'react';
import type { CbtPaperQuestion } from '@/types/assessments/cbtDesk';

/** One question the lecturer put on the paper, with the mark they typed for it. */
export type PaperRow = {
    /** The question this row places. It is also the row's identity, so a row survives a refetch. */
    question: string;
    prompt: string;
    kind: string;
    bank: string;
    points: string;
};

/** Marks counted in hundredths, so a paper of 0.25-mark questions still adds up exactly. */
function cents(value: string): number {
    const amount = Number(value.trim());

    return Number.isFinite(amount) && amount > 0 ? Math.round(amount * 100) : 0;
}

/** The marks assigned across these rows, said the way they were typed. */
export function assignedMarks(rows: PaperRow[]): string {
    return String(rows.reduce((total, row) => total + cents(row.points), 0) / 100);
}

/** The obtainable total as hundredths; anything unreadable holds the paper at zero. */
export function obtainableCents(value: string): number {
    return cents(value);
}

/** Whether the marks assigned are more than this paper can reach. */
export function assignsTooMuch(rows: PaperRow[], obtainable: string): boolean {
    const total = obtainableCents(obtainable);

    return total > 0 && rows.reduce((sum, row) => sum + cents(row.points), 0) > total;
}

/** Whether this row carries a mark the paper can post. */
export function isMarked(row: PaperRow): boolean {
    return cents(row.points) > 0;
}

function rowOf(question: CbtPaperQuestion): PaperRow {
    return {
        question: question.id,
        prompt: question.prompt,
        kind: question.kind,
        bank: question.bank,
        points: '',
    };
}

/**
 * The questions chosen for the paper and the mark each carries. The rows are the paper's order, so the
 * payload is written straight from this list.
 */
export function usePaperRows(): {
    rows: PaperRow[];
    add: (question: CbtPaperQuestion) => void;
    remove: (question: string) => void;
    mark: (question: string, points: string) => void;
    clear: () => void;
} {
    const [rows, setRows] = useState<PaperRow[]>([]);

    const add = useCallback((question: CbtPaperQuestion) => {
        setRows((current) =>
            current.some((row) => row.question === question.id) ? current : [...current, rowOf(question)],
        );
    }, []);

    const remove = useCallback((question: string) => {
        setRows((current) => current.filter((row) => row.question !== question));
    }, []);

    const mark = useCallback((question: string, points: string) => {
        setRows((current) =>
            current.map((row) => (row.question === question ? { ...row, points } : row)),
        );
    }, []);

    const clear = useCallback(() => setRows([]), []);

    return { rows, add, remove, mark, clear };
}
