import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { MountedDialog } from '@/components/ui/overlays/MountedDialog';
import { questionKindLabels } from '@/types/assessments/cbtDesk';
import { promptPreview, plainPrompt } from './promptPreview';
import { bankMarks, rowsOfBank, unmarkedRows } from './usePaperRows';
import type { CbtPaperQuestion } from '@/types/assessments/cbtDesk';
import type { PaperRow } from './usePaperRows';

type Props = {
    /** The bank being configured: its topic is the title, its id groups the questions. */
    bank: { id: string; title: string };
    /** Every question this bank holds that the chosen palette could list. */
    questions: CbtPaperQuestion[];
    /** The whole paper, so the marks set here add up against the total the section reports. */
    rows: PaperRow[];
    /** Whether the palette had to cut the questions short. */
    truncated: boolean;
    mark: (question: string, points: string) => void;
    toggle: (question: CbtPaperQuestion) => void;
    close: () => void;
};

type RowProps = {
    question: CbtPaperQuestion;
    row: PaperRow | undefined;
    mark: (question: string, points: string) => void;
    toggle: (question: CbtPaperQuestion) => void;
};

/** One question of the bank: ticked onto the paper, and only then asked for its mark. */
function BankQuestionRow({ question, row, mark, toggle }: RowProps) {
    const id = useId();
    const promptId = `${id}-prompt`;
    const marksId = `${id}-marks`;
    const chosen = row !== undefined;

    return (
        <li className="grid min-w-0 gap-2">
            <Label htmlFor={id} className="flex cursor-pointer items-start gap-2.5 leading-normal">
                <Checkbox
                    id={id}
                    aria-labelledby={promptId}
                    className="mt-0.5"
                    checked={chosen}
                    onCheckedChange={() => toggle(question)}
                />
                <span className="grid min-w-0 gap-0.5">
                    <span id={promptId} className="text-[13px] text-ink-800">
                        {promptPreview(question.prompt)}
                    </span>
                    <span className="text-xs text-ink-500">
                        {questionKindLabels[question.kind] ?? question.kind}
                    </span>
                </span>
            </Label>
            {chosen && (
                <Label
                    htmlFor={marksId}
                    className="flex flex-wrap items-center gap-2 pl-7 text-xs text-ink-500 leading-normal"
                >
                    Marks this question carries
                    <Input
                        id={marksId}
                        type="number"
                        className="w-24"
                        min="0.01"
                        max="1000"
                        step="0.01"
                        inputMode="decimal"
                        value={row.points}
                        onChange={(event) => mark(question.id, event.target.value)}
                    />
                </Label>
            )}
        </li>
    );
}

/**
 * The questions of one bank, chosen where the paper is built.
 *
 * The bank is opened from its row rather than mixed with the other banks, so the lecturer is looking at one
 * shelf at a time. Ticking a question puts it on the paper and asks what it carries; unticking takes it off
 * again. Nothing is saved here: the drawer's own form posts what this dialog changed.
 */
export function PaperBankDialog({ bank, questions, rows, truncated, mark, toggle, close }: Props) {
    const titleId = useId();
    const [term, setTerm] = useState('');
    const query = term.trim().toLowerCase();
    const shown = questions.filter((question) => plainPrompt(question.prompt).toLowerCase().includes(query));
    const selected = rowsOfBank(rows, bank.id);
    const missing = unmarkedRows(selected);

    return (
        <MountedDialog
            labelledBy={titleId}
            close={close}
            wrapTabFocus
            className="m-auto w-[calc(100%-1.5rem)] max-w-2xl rounded-xl bg-white p-5 text-sm shadow-xl backdrop:bg-ink-900/45"
        >
            <div className="grid gap-4">
                <div className="grid min-w-0 gap-0.5">
                    <h2
                        id={titleId}
                        className="text-base font-semibold text-ink-900"
                    >
                        {bank.title}
                    </h2>
                    <p className="text-[13px] text-ink-500">
                        Tick the questions this paper takes from the bank and say what each carries.
                    </p>
                </div>
                <Label className="grid min-w-0 gap-1.5 leading-normal">
                    Find a question in this bank
                    <span className="relative">
                        <SearchIcon
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-500"
                        />
                        <Input
                            type="search"
                            className="pl-9"
                            autoComplete="off"
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                        />
                    </span>
                </Label>
                {questions.length === 0 ? (
                    <p role="status" className="text-sm text-ink-500">
                        This bank holds no question yet, so it can add nothing to the paper.
                    </p>
                ) : (
                    <ul className="grid max-h-[45vh] min-w-0 gap-3 overflow-auto pr-1">
                        {shown.map((question) => (
                            <BankQuestionRow
                                key={question.id}
                                question={question}
                                row={rows.find((row) => row.question === question.id)}
                                mark={mark}
                                toggle={toggle}
                            />
                        ))}
                        {shown.length === 0 && (
                            <li>
                                <p role="status" className="text-sm text-ink-500">
                                    No question of this bank says that.
                                </p>
                            </li>
                        )}
                    </ul>
                )}
                {questions.length > 0 && truncated && (
                    <p role="status" className="text-xs text-ink-500">
                        The course has more questions than this list can hold, so narrow the banks if the one
                        you want is missing.
                    </p>
                )}
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="grid min-w-0 gap-0.5">
                        <p role="status" className="text-sm font-medium text-ink-700">
                            {selected.length} of {questions.length} ticked from this bank
                        </p>
                        <p className="text-xs text-ink-500">
                            {bankMarks(rows, bank.id)} marks from this bank ·{' '}
                            {missing === 0
                                ? 'every ticked question carries a mark'
                                : `${missing} ${missing === 1 ? 'needs' : 'need'} a mark`}
                        </p>
                    </div>
                    <Button type="button" onClick={close}>
                        Done
                    </Button>
                </div>
            </div>
        </MountedDialog>
    );
}
