import { Card } from '@/components/ui/layout/Card';
import type { PaperQuestion, QuestionProgress } from './paperProps';

const CHIP_BASE = 'flex h-9 items-center justify-center rounded-lg text-[13px] font-semibold transition-colors';

type Props = {
    questions: PaperQuestion[];
    progress: Record<string, QuestionProgress>;
    /** Which question the page has revealed, so its chip reads as the current one. */
    revealed: number;
    onReveal: (index: number) => void;
};

/**
 * The paper's index: one button per question, filled when the server has accepted an answer for it.
 *
 * The count is the acknowledged one, so a half-typed answer with a save still in flight, or one that
 * failed, is not counted until the server says it holds it.
 */
export function PaperNavigator({ questions, progress, revealed, onReveal }: Props) {
    const saved = questions.filter((question) => progress[question.id]?.answered).length;

    return (
        <Card
            title="Question palette"
            subtitle="Answered and current"
        >
            <div className="grid grid-cols-6 gap-2">
                {questions.map((question, index) => (
                    <Chip
                        key={question.id}
                        answered={Boolean(progress[question.id]?.answered)}
                        current={index === revealed}
                        index={index}
                        total={questions.length}
                        onReveal={onReveal}
                    />
                ))}
            </div>
            <p className="mt-4 text-[13px] text-ink-600">
                Saved answers: {saved} of {questions.length}
            </p>
            <div className="mt-4 flex flex-wrap gap-x-4 gap-y-2 border-t border-ink-100 pt-3 text-[11px] text-ink-500">
                <span className="flex items-center gap-1.5">
                    <span className="h-3 w-3 rounded bg-brand-700" />
                    Answered
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="h-3 w-3 rounded border border-ink-300 bg-white" />
                    Not answered
                </span>
            </div>
        </Card>
    );
}

type ChipProps = {
    answered: boolean;
    current: boolean;
    index: number;
    total: number;
    onReveal: (index: number) => void;
};

/** Fill means saved and outline means not, so the two states survive a greyscale render as well. */
function Chip({ answered, current, index, total, onReveal }: ChipProps) {
    const state = answered ? 'Answered' : 'Not answered';
    const tone = answered
        ? 'bg-brand-700 text-white'
        : 'border border-ink-200 bg-white text-ink-600 hover:border-ink-300';
    const ring = current ? ' ring-2 ring-brand-500 ring-offset-2' : '';

    return (
        <button
            type="button"
            aria-current={current ? 'true' : undefined}
            aria-label={`Question ${index + 1} of ${total}, ${state}`}
            className={`${CHIP_BASE} ${tone}${ring}`}
            onClick={() => onReveal(index)}
        >
            {index + 1}
        </button>
    );
}
