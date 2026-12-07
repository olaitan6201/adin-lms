import { useCallback, useState } from 'react';
import type { CbtPaperQuestion } from '@/types/assessments/cbtDesk';

/** One question the lecturer put on the paper, with the mark they set for it. */
export type PaperRow = {
    /** The question this row places. It is also the row's identity, so a row survives a refetch. */
    question: string;
    prompt: string;
    kind: string;
    /** The topic of the bank the question came from, said the way the desk says it. */
    bank: string;
    /** That bank's record, which is how the paper groups its rows one bank at a time. */
    bankId: string;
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

/** The rows this paper takes from one bank. */
export function rowsOfBank(rows: PaperRow[], bank: string): PaperRow[] {
    return rows.filter((row) => row.bankId === bank);
}

/** The marks one bank's questions carry on this paper, said the way they were typed. */
export function bankMarks(rows: PaperRow[], bank: string): string {
    return assignedMarks(rowsOfBank(rows, bank));
}

/** How many questions on the paper still have no mark, so the desk can say what is missing. */
export function unmarkedRows(rows: PaperRow[]): number {
    return rows.filter((row) => !isMarked(row)).length;
}

/**
 * The questions the paper actually carries: the drafted rows of a bank that is still chosen and, once the
 * palette of those banks has been read, only the questions that palette still offers. A row keeps its mark
 * across the refetch of a changed palette, and dropping a bank drops its questions with it.
 */
export function carriedRows(
    rows: PaperRow[],
    palette: CbtPaperQuestion[],
    banks: string[],
    listed: boolean,
): PaperRow[] {
    const ofChosen = rows.filter((row) => banks.includes(row.bankId));

    if (!listed) {
        return ofChosen;
    }

    return ofChosen.filter((row) => palette.some((question) => question.id === row.question));
}

function rowOf(question: CbtPaperQuestion): PaperRow {
    return {
        question: question.id,
        prompt: question.prompt,
        kind: question.kind,
        bank: question.bank,
        bankId: question.bankId,
        points: '',
    };
}

/**
 * The questions chosen for the paper and the mark each carries. The rows are the paper's order, so the
 * payload is written straight from this list, and a bank the lecturer stops choosing keeps nothing of its
 * questions here — the drawer drops them.
 */
export function usePaperRows(): {
    rows: PaperRow[];
    toggle: (question: CbtPaperQuestion) => void;
    mark: (question: string, points: string) => void;
    clear: () => void;
} {
    const [rows, setRows] = useState<PaperRow[]>([]);

    const toggle = useCallback((question: CbtPaperQuestion) => {
        setRows((current) =>
            current.some((row) => row.question === question.id)
                ? current.filter((row) => row.question !== question.id)
                : [...current, rowOf(question)],
        );
    }, []);

    const mark = useCallback((question: string, points: string) => {
        setRows((current) =>
            current.map((row) => (row.question === question ? { ...row, points } : row)),
        );
    }, []);

    const clear = useCallback(() => setRows([]), []);

    return { rows, toggle, mark, clear };
}
