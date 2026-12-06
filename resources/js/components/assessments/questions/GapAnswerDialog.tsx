import { useId } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { MountedDialog } from '@/components/ui/overlays/MountedDialog';
import { ChipListInput } from './ChipListInput';
import { OrdinalDisc } from './OrdinalDisc';
import type { GapPanel } from './gapMarkers';

type Props = {
    /** The blank the author pressed, with the sentence it sits in. */
    panel: GapPanel;
    values: string[];
    onChange: (values: string[]) => void;
    error?: string;
    close: () => void;
};

const settledHint =
    'More than one is fine — people spell the same thing different ways. Answers are checked ignoring capital letters and extra spaces.';

const missingHint = 'This gap has no accepted answer yet — the candidate cannot score it.';

/**
 * The accepted answers for one blank, opened by pressing that blank in the question.
 *
 * One gap at a time is the whole point: the author is looking at the sentence the blank sits in, so the list
 * is written against it rather than hunted for in a panel below the question. What is typed here is posted by
 * the form, not by this dialog, so closing it keeps the answers for every other gap and this one too. The
 * input takes focus on the way in, because writing an answer is why the dialog was opened.
 */
export function GapAnswerDialog({ panel, values, onChange, error, close }: Props) {
    const titleId = useId();
    const position = panel.ordinal - 1;
    const missing = values.length === 0;

    return (
        <MountedDialog
            labelledBy={titleId}
            close={close}
            wrapTabFocus
            className="m-auto w-full max-w-lg rounded-xl bg-white p-5 text-sm shadow-xl backdrop:bg-ink-900/45"
        >
            <div className="grid gap-4">
                <div className="flex items-center gap-2">
                    <OrdinalDisc position={panel.ordinal} amber={missing} />
                    <h2
                        id={titleId}
                        className="text-base font-semibold text-ink-900"
                    >
                        {`Accepted answers for gap ${panel.ordinal}`}
                    </h2>
                </div>
                {panel.excerpt !== '' && (
                    <div className="grid min-w-0 gap-0.5">
                        <span className="text-[11.5px] font-medium uppercase tracking-wide text-ink-500">
                            In the question
                        </span>
                        <span className="text-[13px] text-ink-600">{panel.excerpt}</span>
                    </div>
                )}
                <ChipListInput
                    name={`gaps[${position}]`}
                    post={false}
                    autoFocus
                    label={`Accepted answers for gap ${panel.ordinal}`}
                    values={values}
                    onChange={onChange}
                    noun="answers"
                    maximum={10}
                    addLabel="Add an answer"
                    placeholder="Type an accepted answer"
                    emptyNote="No answer yet. The candidate cannot get this one right until you add one."
                    hint={missing ? missingHint : settledHint}
                    error={error}
                />
                <div className="flex justify-end">
                    <Action
                        variant="primary"
                        onClick={close}
                    >
                        Done
                    </Action>
                </div>
            </div>
        </MountedDialog>
    );
}
