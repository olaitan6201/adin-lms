import { Button } from '@/components/ui/button';
import { OutcomeStatementForm } from './OutcomeStatementForm';
import type { Outcome } from './catalogueTypes';

/** One recorded outcome with the revise door it carries, opening the editor only when it is asked for. */
export function OutcomeLine({ outcome, open, onRevise, onDone, saved }: {
    outcome: Outcome;
    open: boolean;
    onRevise: () => void;
    onDone: () => void;
    saved: string;
}) {
    const door = outcome.doors.update;

    return (
        <li className="grid gap-2 rounded-md border border-ink-100 p-3">
            <p className="text-sm">{outcome.statement}</p>
            {door && !open && (
                <div>
                    <Button
                        type="button"
                        size="xs"
                        variant="ghost"
                        onClick={onRevise}
                    >
                        Revise
                    </Button>
                </div>
            )}
            {door && open && (
                <OutcomeStatementForm
                    action={door}
                    method="patch"
                    label="Save outcome"
                    saved={saved}
                    initial={outcome.statement}
                    onCancelled={onDone}
                />
            )}
        </li>
    );
}
