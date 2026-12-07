import { Button } from '@/components/ui/button';
import { DrawerSection } from '../admin/DrawerSection';
import { PaperMarks } from './PaperMarks';
import { PaperPicker } from './PaperPicker';
import { PaperTotals } from './PaperTotals';
import type { PaperRow } from './usePaperRows';
import type { PaperStatus } from './usePaperQuestions';
import type { CbtPaperQuestion } from '@/types/assessments/cbtDesk';

type Props = {
    /** Where the question lookup stands. */
    status: PaperStatus;
    questions: CbtPaperQuestion[];
    truncated: boolean;
    /** The refusal on the paper as a whole, which is where the assigned marks are read. */
    error?: string;
    errors: Record<string, string>;
    /** The questions on the paper, in the order they are posted. */
    rows: PaperRow[];
    assigned: string;
    obtainable: string;
    over: boolean;
    add: (question: CbtPaperQuestion) => void;
    mark: (question: string, points: string) => void;
    remove: (question: string) => void;
    retry: () => void;
};

/**
 * The paper itself: the questions of the chosen banks, the mark each carries and the running total.
 * The banks above are only the palette — nothing reaches a sitting that is not named here.
 */
export function PaperBuilder({
    status,
    questions,
    truncated,
    error,
    errors,
    rows,
    assigned,
    obtainable,
    over,
    add,
    mark,
    remove,
    retry,
}: Props) {
    return (
        <DrawerSection title="The paper">
            {status === 'idle' && (
                <p role="status" className="text-sm text-ink-500">
                    Choose at least one bank above to see the questions you can put on this paper.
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
                    <PaperPicker
                        questions={questions}
                        chosen={rows.map((row) => row.question)}
                        truncated={truncated}
                        add={add}
                    />
                    <PaperMarks
                        rows={rows}
                        errors={errors}
                        mark={mark}
                        remove={remove}
                    />
                    <PaperTotals
                        assigned={assigned}
                        obtainable={obtainable}
                        over={over}
                    />
                </>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </DrawerSection>
    );
}
