import { Note } from '@/components/ui/feedback/Note';
import { ChipListInput } from './ChipListInput';
import { OrdinalDisc } from './OrdinalDisc';
import type { QuestionDraft } from './useQuestionDraft';
import type { FormErrors } from './formErrors';

type Props = {
    draft: QuestionDraft;
    errors: FormErrors;
};

const panelHint =
    'More than one is fine — people spell the same thing different ways. Answers are checked ignoring capital letters and extra spaces.';

const emptyHint = 'This gap has no accepted answer yet — the candidate cannot score it.';

function panelError(errors: FormErrors, position: number): string | undefined {
    return Object.entries(errors).find(([key]) => key === `gaps.${position}` || key.startsWith(`gaps.${position}.`))?.[1];
}

/**
 * One accepted-answer list for every blank the author placed in the question.
 *
 * The panels follow the question: the number on a panel is the number in the blank, so nothing here asks
 * a lecturer to learn a notation. Lists are posted in that same order, which is how the marker reads them
 * back, and a panel keeps what it holds when a blank is placed before it.
 */
export function GapAnswers({ draft, errors }: Props) {
    const { panels, answers, editAnswers, gapsComplete } = draft;

    if (panels.length === 0) {
        return (
            <Note amber>
                No blank in the question yet. Put the cursor where one belongs and press{' '}
                <strong>Insert gap</strong> in the toolbar above the question.
            </Note>
        );
    }

    return (
        <div className="grid min-w-0 gap-3 rounded-lg border border-ink-200 p-4">
            <div className="grid min-w-0 gap-1">
                <span className="label">Answers for each gap</span>
                <span className="hint">One list for each gap. The number matches the number in the question.</span>
            </div>
            <ol className="grid gap-3">
                {panels.map((panel) => {
                    const held = answers[panel.identity] ?? [];
                    const missing = held.length === 0;

                    return (
                        <li key={panel.identity} className="grid min-w-0 gap-2 rounded-lg border border-ink-100 p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <OrdinalDisc position={panel.ordinal} amber={missing} />
                                <span className="text-sm font-medium text-ink-800">Gap {panel.ordinal}</span>
                            </div>
                            {panel.excerpt !== '' && (
                                <div className="grid min-w-0 gap-0.5">
                                    <span className="text-[11.5px] font-medium uppercase tracking-wide text-ink-500">
                                        In the question
                                    </span>
                                    <span className="text-[11.5px] text-ink-500">{panel.excerpt}</span>
                                </div>
                            )}
                            <ChipListInput
                                name={`gaps[${panel.ordinal - 1}]`}
                                label={`Accepted answers for gap ${panel.ordinal}`}
                                values={held}
                                onChange={(values) => editAnswers(panel.identity, values)}
                                noun="answers"
                                maximum={10}
                                addLabel="Add an answer"
                                placeholder="Type an accepted answer"
                                emptyNote="No answer yet. The candidate cannot get this one right until you add one."
                                hint={missing ? emptyHint : panelHint}
                                error={panelError(errors, panel.ordinal - 1)}
                            />
                        </li>
                    );
                })}
            </ol>
            {!gapsComplete && (
                <p aria-live="polite" className="hint text-amber-800">
                    A gap without an accepted answer cannot be scored. Fill the list on each panel above.
                </p>
            )}
        </div>
    );
}
