import { RichTextField } from '@/components/ui/controls/RichTextField';
import { Note } from '@/components/ui/feedback/Note';
import { fieldError, type FormErrors } from './formErrors';
import { KeywordsInput } from './KeywordsInput';
import type { QuestionDraft } from './useQuestionDraft';

type Props = {
    draft: QuestionDraft;
    errors: FormErrors;
    /** The desk endpoint that stores a picture attached to the guide. */
    figures?: string;
};

const guideHint =
    'What a marker should look for. Say what an answer must cover and what each part is worth — “2 marks for naming the enzyme, 1 for the product”.';

/**
 * What a marker reads when a person, rather than the desk, awards the score.
 *
 * The guide carries the expectation and the key points carry the phrases a good answer mentions, so a
 * second marker finds the same parts of the same script. Neither is posted for a kind the desk marks by
 * itself, and both stay in the draft if the author moves to another type and back.
 */
export function MarkingGuide({ draft, errors, figures }: Props) {
    return (
        <div className="grid min-w-0 gap-4">
            {draft.kind === 'short_answer' && (
                <Note tone="sky">
                    Short answers are marked by hand. A guide and a few key points make that quicker and
                    more consistent between markers.
                </Note>
            )}
            <RichTextField
                name="guide"
                label="Marking guide"
                fieldLabel
                required={false}
                value={draft.guide}
                onChange={draft.setGuide}
                figures={figures}
                maxLength={5000}
                placeholder="Write what a full answer contains."
                hint={guideHint}
                error={fieldError(errors, 'guide')}
            />
            <KeywordsInput
                values={draft.keywords}
                onChange={draft.setKeywords}
                error={fieldError(errors, 'keywords')}
            />
        </div>
    );
}
