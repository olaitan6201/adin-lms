import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DrawerSection } from '../admin/DrawerSection';
import { PaperBankDialog } from './PaperBankDialog';
import { PaperFields } from './PaperFields';
import { PaperTotals } from './PaperTotals';
import { bankMarks, rowsOfBank, unmarkedRows } from './usePaperRows';
import type { PaperRow } from './usePaperRows';
import type { PaperStatus } from './usePaperQuestions';
import type { CbtBlueprintBank, CbtPaperQuestion } from '@/types/assessments/cbtDesk';
import type { ReferenceOption } from '@/components/forms/referenceOptions';

type Props = {
    /** Where the question lookup stands. */
    status: PaperStatus;
    /** The banks picked above: one row each, and the only banks this paper can be built from. */
    banks: ReferenceOption[];
    /** What each bank of the course holds, read from the item's blueprint. */
    blueprint: CbtBlueprintBank[];
    /** The questions of those banks, which the dialogs of this section are configured from. */
    palette: CbtPaperQuestion[];
    truncated: boolean;
    /** The refusal on the paper as a whole. */
    error?: string;
    /** The questions this paper carries, in the order they are posted. */
    rows: PaperRow[];
    assigned: string;
    obtainable: string;
    over: boolean;
    mark: (question: string, points: string) => void;
    toggle: (question: CbtPaperQuestion) => void;
    retry: () => void;
};

type BankProps = {
    bank: ReferenceOption;
    /** How many questions the bank holds, or null while the blueprint has not said. */
    holds: number | null;
    /** The questions of this bank that the lookup returned. */
    questions: CbtPaperQuestion[];
    /** Everything the paper carries, so the bank's own marks can be read out of it. */
    rows: PaperRow[];
    open: (bank: ReferenceOption) => void;
};

/** One bank of the paper: how much of it was taken, what those questions carry, and the door to change it. */
function BankRow({ bank, holds, questions, rows, open }: BankProps) {
    const taken = rowsOfBank(rows, bank.value);
    const missing = unmarkedRows(taken);
    const needWord = missing === 1 ? 'needs' : 'need';

    return (
        <li className="grid min-w-0 gap-2 rounded-lg border border-ink-100 p-3">
            <div className="flex items-start justify-between gap-3">
                <span className="grid min-w-0 gap-0.5">
                    <span className="text-[13px] font-medium text-ink-800">{bank.label}</span>
                    <span className="text-xs text-ink-500">
                        {holds === null
                            ? `${questions.length} ${questions.length === 1 ? 'question' : 'questions'} listed here`
                            : `${holds} ${holds === 1 ? 'question' : 'questions'} in this bank`}
                    </span>
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => open(bank)}
                >
                    {taken.length === 0 ? 'Choose questions' : 'Change'}
                </Button>
            </div>
            <p role="status" className="text-xs text-ink-600">
                {taken.length} of {holds ?? questions.length} selected · {bankMarks(rows, bank.value)} marks
                {missing > 0 ? ` · ${missing} ${needWord} a mark` : ''}
            </p>
        </li>
    );
}

/**
 * The paper itself: the banks it was built from, one row each, and what their questions carry.
 *
 * The banks picked above are the palette, and this section lists exactly those, so no question of a bank that
 * was not chosen can reach a sitting. What a bank contributes is set inside that bank's own dialog rather than
 * in one long mixed list of questions, which is how a lecturer keeps the paper in hand.
 */
export function PaperBuilder({
    status,
    banks,
    blueprint,
    palette,
    truncated,
    error,
    rows,
    assigned,
    obtainable,
    over,
    mark,
    toggle,
    retry,
}: Props) {
    const [opening, setOpen] = useState<ReferenceOption | null>(null);

    function chooseBank(bank: ReferenceOption) {
        setOpen(bank);
    }

    function closeBank() {
        setOpen(null);
    }

    return (
        <DrawerSection title="The paper">
            {status === 'idle' && (
                <p role="status" className="text-sm text-ink-500">
                    Choose the banks above, then set the questions each one contributes here.
                </p>
            )}
            {status === 'loading' && (
                <p role="status" className="text-sm text-ink-500">
                    Loading the questions of those banks…
                </p>
            )}
            {status === 'failed' && (
                <div className="grid min-w-0 gap-2">
                    <p role="alert" className="text-sm text-ink-700">
                        The questions of those banks could not be loaded, so the paper cannot be built yet.
                    </p>
                    <Button type="button" variant="outline" onClick={retry}>
                        Try again
                    </Button>
                </div>
            )}
            {status === 'ready' && (
                <>
                    <ul className="grid min-w-0 gap-2">
                        {banks.map((bank) => (
                            <BankRow
                                key={bank.value}
                                bank={bank}
                                holds={blueprint.find((row) => row.id === bank.value)?.items ?? null}
                                questions={palette.filter((question) => question.bankId === bank.value)}
                                rows={rows}
                                open={chooseBank}
                            />
                        ))}
                    </ul>
                    <PaperTotals
                        assigned={assigned}
                        obtainable={obtainable}
                        over={over}
                    />
                    <PaperFields rows={rows} />
                </>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {opening !== null && status === 'ready' && (
                <PaperBankDialog
                    bank={{ id: opening.value, title: opening.label }}
                    questions={palette.filter((question) => question.bankId === opening.value)}
                    rows={rows}
                    truncated={truncated}
                    mark={mark}
                    toggle={toggle}
                    close={closeBank}
                />
            )}
        </DrawerSection>
    );
}
