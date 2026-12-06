import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Button } from '@/components/ui/button';
import { gapMarkers } from '../questions/gapMarkers';
import { GapFillAnswer } from './GapFillAnswer';
import { MatchingAnswer } from './MatchingAnswer';
import { PromptText } from '../questions/PromptText';
import { useAnswerAutosave, type Question } from './useAnswerAutosave';

export type { AnswerValue, Question } from './useAnswerAutosave';

/** One question on the paper, with the answer kept saved as the candidate types. */
export function Answer({
    question: q,
    url,
    active,
    onProgress,
}: {
    question: Question;
    url: string;
    active: boolean;
    onProgress: (id: string, dirty: boolean, answered: boolean) => void;
}) {
    const { value, edit, message, failed, retrySave } = useAnswerAutosave({
        question: q,
        url,
        active,
        onProgress,
    });
    const markers = q.kind === 'gap_fill' ? gapMarkers(q.prompt) : [];
    const answers = typeof value === 'object' ? value : {};

    function fill(marker: string, text: string) {
        edit({ ...answers, [marker]: text });
    }

    return (
        <div className="grid min-w-0 gap-3">
            {q.kind === 'matching' && q.matching ? (
                <MatchingAnswer
                    question={q}
                    value={value}
                    active={active}
                    onEdit={edit}
                />
            ) : markers.length > 0 ? (
                <GapFillAnswer
                    prompt={q.prompt}
                    answers={answers}
                    active={active}
                    onChange={fill}
                />
            ) : q.options.length ? (
                <fieldset className="grid gap-2" disabled={!active}>
                    <legend className="mb-3 font-semibold">
                        <PromptText text={q.prompt} />
                    </legend>
                    {q.options.map((option) => (
                        <label
                            key={option}
                            className="flex items-start gap-3 rounded-xl border p-3 has-checked:border-brand-700 has-checked:bg-brand-50"
                        >
                            <input
                                type="radio"
                                name={`answer-${q.id}`}
                                checked={value === option}
                                className="mt-1 accent-brand-700"
                                onChange={() => edit(option)}
                            />
                            {option}
                        </label>
                    ))}
                    {active && value !== '' && (
                        <button
                            type="button"
                            className="btn btn-ghost justify-self-start"
                            onClick={() => edit('')}
                        >
                            Clear answer
                        </button>
                    )}
                </fieldset>
            ) : (
                <Label className="grid min-w-0 gap-2 leading-normal">
                    <PromptText text={q.prompt} />
                    <Textarea
                        className="min-h-36"
                        disabled={!active}
                        value={String(value)}
                        onChange={(event) => edit(event.target.value)}
                    />
                </Label>
            )}
            <span className="text-sm text-muted-foreground" role="status">
                {message}
            </span>
            {failed && <Button onClick={retrySave}>Retry save</Button>}
        </div>
    );
}
