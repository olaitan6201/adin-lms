import { Answer } from './Answer';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { marksLabel, questionFace } from './questionFaces';
import type { PaperQuestion } from './paperProps';

const SUBTITLE = 'Answer every part. You may revisit a question at any time before the window closes.';

type Props = {
    question: PaperQuestion;
    index: number;
    total: number;
    attempt: string;
    active: boolean;
    revealed: boolean;
    onProgress: (id: string, dirty: boolean, answered: boolean) => void;
    /** Lets the page move focus into the panel it has just revealed. */
    onPanel: (id: string, node: HTMLElement | null) => void;
};

/**
 * One mounted question on the paper.
 *
 * A question the learner is not looking at is hidden rather than unmounted, because the answer editor
 * keeps its unsent keystrokes in that tree: unmounting would drop them, and the autosave hook has no
 * flush on unmount. Hidden sections keep saving in the background, exactly as they did stacked on screen.
 */
export function PaperQuestionCard({
    question,
    index,
    total,
    attempt,
    active,
    revealed,
    onProgress,
    onPanel,
}: Props) {
    const face = questionFace(question.kind);

    return (
        <section
            aria-label={`Question ${index + 1} of ${total}`}
            className="scroll-mt-6"
            hidden={!revealed}
            id={`question-${question.id}`}
            inert={!revealed}
            ref={(node) => {
                onPanel(question.id, node);
            }}
            tabIndex={-1}
        >
            <Card
                title={`Question ${index + 1} of ${total}`}
                subtitle={active ? SUBTITLE : undefined}
                actions={
                    <>
                        <Badge tone={face.tone}>{face.label}</Badge>
                        <Badge tone="slate">{marksLabel(question.marks)}</Badge>
                    </>
                }
            >
                <Answer
                    question={question}
                    url={`/attempts/${attempt}/answers/${question.id}`}
                    active={active}
                    onProgress={onProgress}
                />
            </Card>
        </section>
    );
}
