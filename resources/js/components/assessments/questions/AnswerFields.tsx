import { hasAnswerChoice } from '@/components/assessments/contracts';
import { fieldError, type FormErrors } from './formErrors';
import { GapAnswers } from './GapAnswers';
import { MatchingEditor } from './MatchingEditor';
import { OptionsField } from './OptionsField';
import { TrueFalseAnswer } from './TrueFalseAnswer';
import type { QuestionDraft } from './useQuestionDraft';

type Props = {
    draft: QuestionDraft;
    errors: FormErrors;
    /** The blank whose answers are open, for the kind that keeps them in a dialog. */
    gap: number | null;
    onGap: (position: number | null) => void;
};

/**
 * The part of a question that says what is correct, which is different for every objective kind.
 *
 * Each kind shows only what it marks from: options with one of them picked as correct, two words for a
 * statement, a dialog per blank opened from the question, or rows that pair an item with its match. The
 * values themselves live with the form, so moving between kinds edits the same draft rather than a fresh one.
 */
export function AnswerFields({ draft, errors, gap, onGap }: Props) {
    const { kind, choices, accepted } = draft;
    const dropped = accepted !== '' && !choices.includes(accepted);

    if (hasAnswerChoice(kind)) {
        return (
            <OptionsField
                choices={choices}
                accepted={dropped ? '' : accepted}
                onChoices={draft.setChoices}
                onAccepted={draft.setAccepted}
                removedCorrect={dropped}
                error={fieldError(errors, 'options')}
                acceptedError={fieldError(errors, 'accepted')}
            />
        );
    }

    if (kind === 'true_false') {
        return (
            <TrueFalseAnswer
                value={accepted}
                onChange={draft.setAccepted}
                error={fieldError(errors, 'accepted')}
            />
        );
    }

    if (kind === 'gap_fill') {
        return (
            <GapAnswers
                draft={draft}
                errors={errors}
                gap={gap}
                onGap={onGap}
            />
        );
    }

    if (kind === 'matching') {
        return (
            <MatchingEditor
                pairs={draft.pairs}
                onChange={draft.setPairs}
                error={fieldError(errors, 'matching')}
            />
        );
    }

    return null;
}
