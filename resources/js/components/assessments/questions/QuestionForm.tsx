import { Form } from '@inertiajs/react';
import { useId, useState } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { PortalField } from '@/components/forms/PortalForm';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import { isProseKind } from '@/components/assessments/contracts';
import { QuestionKindSelect } from './QuestionKindSelect';
import { AnswerFields } from './AnswerFields';
import { BankContext } from './BankContext';
import { revisionNote } from './questionCopy';
import { fieldError, unclaimedErrors } from './formErrors';
import { questionHints, questionPlaceholder } from './questionCopy';
import { MarkingGuide } from './MarkingGuide';
import { Note } from '@/components/ui/feedback/Note';
import { QuestionSaveRow } from './QuestionSaveRow';
import { useQuestionDraft } from './useQuestionDraft';
import type { QuestionFormValues } from '@/components/assessments/contracts';

type Props = {
    action: string;
    method?: 'post' | 'put';
    initial?: Partial<QuestionFormValues>;
    submitLabel: string;
    cancelHref: string;
    /** The course a newly created bank belongs to. */
    course?: string;
    /** The bank the question joins, when it already exists. */
    bank?: string;
    /** The bank this editor belongs to, shown as fixed context. */
    bankTopic?: string;
    /** The bank's course line, shown under its topic: "BIO 302 · Biochemistry for Third Year". */
    bankCourse?: string;
    /** The revision being opened, so the form can say what saving does to the papers already scheduled. */
    revision?: number;
    /** The desk endpoint that stores a picture attached to the question or the guide. */
    figures?: string;
    onSuccess?: () => void;
};

/**
 * The question authoring form: where it is filed, the kind, the question and whatever the kind marks from.
 *
 * Every kind shows only the fields it stores an answer in, and nothing a marker has to retype by hand — the
 * correct choice is picked from the options, the blanks are placed with a button, and a matching pair is one
 * row. The answers live above the sections so changing the type does not throw away work.
 */
export function QuestionForm({
    action,
    method = 'post',
    initial,
    submitLabel,
    cancelHref,
    course,
    bank,
    bankTopic,
    bankCourse,
    revision,
    figures,
    onSuccess,
}: Props) {
    const draft = useQuestionDraft(initial);
    const topicHint = useId();
    const [gap, setGap] = useState<number | null>(null);
    const topicField = method === 'post' && bank === undefined;
    const [topic, setTopic] = useState(initial?.topic ?? '');
    const namedTopic = bankTopic ?? topic;
    const dirty = draft.dirty || topic !== (initial?.topic ?? '');
    const storedKind = initial?.kind;

    return (
        <Form
            action={action}
            method={method}
            onSuccess={onSuccess}
            className="grid min-w-0 gap-4 rounded-lg border p-4 sm:p-5 [&_button[type=submit]]:h-auto [&_button[type=submit]]:min-h-9 [&_button[type=submit]]:whitespace-normal"
        >
            {({ processing, errors, wasSuccessful }) => (
                <FormFeedback errors={errors}>
                    {course && <input type="hidden" name="course" value={course} />}
                    {bank && <input type="hidden" name="bank" value={bank} />}
                    {topicField ? (
                        <div className="grid min-w-0 gap-1">
                            <PortalField
                                label="Bank topic"
                                name="topic"
                                required
                                maxLength={191}
                                value={topic}
                                onChange={(event) => setTopic(event.target.value)}
                                error={fieldError(errors, 'topic')}
                                aria-describedby={topicHint}
                            />
                            <span id={topicHint} className="hint">
                                Name what the questions in this bank cover — “Cell respiration”, not “BIO 302
                                questions”. You cannot rename a bank after a question is in it.
                            </span>
                        </div>
                    ) : (
                        <BankContext topic={namedTopic} course={bankCourse} revision={revision} />
                    )}
                    {revision !== undefined && <Note tone="sky">{revisionNote(revision)}</Note>}
                    <QuestionKindSelect
                        kind={draft.kind}
                        storedKind={storedKind}
                        change={draft.setKind}
                    />
                    <RichTextField
                        name="prompt"
                        label="Question"
                        fieldLabel
                        value={initial?.prompt}
                        required
                        figures={figures}
                        gaps={draft.kind === 'gap_fill'}
                        gapCounts={draft.gapCounts}
                        onGapSelect={setGap}
                        onGaps={draft.setDraft}
                        maxLength={12000}
                        placeholder={questionPlaceholder}
                        hint={questionHints[draft.kind]}
                        error={fieldError(errors, 'prompt')}
                    />
                    {isProseKind(draft.kind) ? (
                        <MarkingGuide draft={draft} errors={errors} figures={figures} />
                    ) : (
                        <AnswerFields
                            draft={draft}
                            errors={errors}
                            gap={gap}
                            onGap={setGap}
                        />
                    )}
                    {unclaimedErrors(errors).map(([key, message]) => (
                        <p role="alert" key={key} className="text-xs text-rose-700">
                            {message}
                        </p>
                    ))}
                    <QuestionSaveRow
                        dirty={dirty}
                        processing={processing}
                        submitLabel={submitLabel}
                        cancelHref={cancelHref}
                        topic={namedTopic}
                        revision={revision}
                        successful={wasSuccessful}
                    />
                </FormFeedback>
            )}
        </Form>
    );
}
