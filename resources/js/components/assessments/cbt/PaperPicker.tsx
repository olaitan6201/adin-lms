import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchIcon } from '@/components/icons/SearchIcon';
import { questionKindLabels } from '@/types/assessments/cbtDesk';
import type { CbtPaperQuestion } from '@/types/assessments/cbtDesk';

type Props = {
    /** The questions the chosen banks hold, newest revision each. */
    questions: CbtPaperQuestion[];
    /** The questions already on the paper, so none is offered twice. */
    chosen: string[];
    /** Whether the lookup had to cut the list short. */
    truncated: boolean;
    add: (question: CbtPaperQuestion) => void;
};

function matches(question: CbtPaperQuestion, term: string): boolean {
    const query = term.trim().toLowerCase();

    if (query === '') {
        return true;
    }

    return (
        question.prompt.toLowerCase().includes(query) ||
        question.bank.toLowerCase().includes(query)
    );
}

/**
 * The choosing half of the paper: the questions of the banks above, each added to the paper with the
 * mark it carries. The list is what the course holds, so nothing here is typed as a reference.
 */
export function PaperPicker({ questions, chosen, truncated, add }: Props) {
    const id = useId();
    const countId = `${id}-count`;
    const [term, setTerm] = useState('');
    const shown = questions.filter((question) => matches(question, term));

    return (
        <div className="grid min-w-0 gap-2">
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                Find a question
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
                        aria-describedby={countId}
                        onChange={(event) => setTerm(event.target.value)}
                    />
                </span>
            </Label>
            <p
                id={countId}
                role="status"
                className="text-sm text-ink-500"
            >
                {shown.length} of {questions.length} questions
                {truncated ? ' · the list is capped at 200, so narrow the banks to see the rest' : ''}
            </p>
            {shown.length === 0 && (
                <p role="status" className="text-sm text-ink-500">
                    {questions.length === 0
                        ? 'The chosen banks hold no question on this course yet.'
                        : 'No question of the chosen banks matches that word.'}
                </p>
            )}
            {shown.length > 0 && (
                <ul className="grid max-h-72 min-w-0 gap-2 overflow-auto pr-1">
                    {shown.map((question) => (
                        <li
                            key={question.id}
                            className="flex items-start justify-between gap-3 rounded-lg border border-ink-100 p-3"
                        >
                            <span className="grid min-w-0 gap-0.5">
                                <span className="text-[13px] leading-snug break-words text-ink-800">
                                    {question.prompt}
                                </span>
                                <span className="text-xs text-ink-500">
                                    {questionKindLabels[question.kind] ?? question.kind} · {question.bank}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={chosen.includes(question.id)}
                                onClick={() => add(question)}
                            >
                                {chosen.includes(question.id) ? 'On the paper' : 'Add'}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
