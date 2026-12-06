import { GapAnswerDialog } from './GapAnswerDialog';
import type { GapPanel } from './gapMarkers';
import type { QuestionDraft } from './useQuestionDraft';
import type { FormErrors } from './formErrors';

type Props = {
    draft: QuestionDraft;
    errors: FormErrors;
    /** The blank whose answers are open, counted from zero in the order of the question. */
    gap: number | null;
    onGap: (position: number | null) => void;
};

const incompleteNote =
    'A gap without an accepted answer cannot be scored. Press the blank in the question to fill its list.';

function panelError(errors: FormErrors, position: number): string | undefined {
    const key = `gaps.${position}`;

    return Object.entries(errors).find(([name]) => name === key || name.startsWith(`${key}.`))?.[1];
}

/** Every refusal about the answer lists, each named by the gap the author counts. */
function gapErrors(errors: FormErrors): string[] {
    return Object.entries(errors)
        .filter(([key]) => key === 'gaps' || key.startsWith('gaps.'))
        .map(([key, message]) => {
            const position = Number(key.split('.')[1]);

            return Number.isNaN(position) ? message : `Gap ${position + 1}: ${message}`;
        });
}

/**
 * The answer lists the record receives, held by the form rather than by the dialog.
 *
 * One list per blank, in reading order, which is how the server letters them. Keeping them here means a
 * dialog that opened and closed cannot take an author's answers with it.
 */
function answerFields(panels: GapPanel[], answers: Record<string, string[]>) {
    return panels.flatMap((panel, position) =>
        (answers[panel.identity] ?? []).map((value, index) => (
            <input
                key={`${panel.identity}-${index}`}
                type="hidden"
                name={`gaps[${position}][]`}
                value={value}
            />
        )),
    );
}

/**
 * The answers for a fill-the-gap question, written one blank at a time from the question itself.
 *
 * Pressing a blank opens its list, so nothing repeats the question's shape back at the author as a panel per
 * gap. Only the sentence the blank sits in is shown, and only the answers for that one gap are asked for.
 */
export function GapAnswers({ draft, errors, gap, onGap }: Props) {
    const { panels, answers, editAnswers, gapsComplete } = draft;
    const opened = gap === null ? undefined : panels.at(gap);

    return (
        <>
            {answerFields(panels, answers)}
            {gapErrors(errors).map((message) => (
                <p role="alert" key={message} className="text-xs text-rose-700">
                    {message}
                </p>
            ))}
            {!gapsComplete && (
                <p aria-live="polite" className="hint text-amber-800">
                    {incompleteNote}
                </p>
            )}
            {opened !== undefined && (
                <GapAnswerDialog
                    panel={opened}
                    values={answers[opened.identity] ?? []}
                    onChange={(values) => editAnswers(opened.identity, values)}
                    error={panelError(errors, opened.ordinal - 1)}
                    close={() => onGap(null)}
                />
            )}
        </>
    );
}
