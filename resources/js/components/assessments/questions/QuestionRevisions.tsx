import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/data-display/Badge';
import type { BankQuestion } from '@/components/assessments/contracts';
import { PromptText } from './PromptText';

/** Rows grouped by bank topic, so the course list reads as the banks it is made of. */
function byTopic(questions: BankQuestion[]): Record<string, BankQuestion[]> {
    return questions.reduce<Record<string, BankQuestion[]>>((result, question) => {
        (result[question.topic] ??= []).push(question);

        return result;
    }, {});
}

/**
 * A bank a schedule draws on keeps its preview but loses the revision door: saving there would rewrite the
 * paper the sitting already issued, so the row names the state instead of offering an action the server refuses.
 */
function RevisionAction({ offering, question }: { offering: string; question: BankQuestion }) {
    if (question.frozen) {
        return (
            <Badge tone="sky">
                Fixed by a schedule
            </Badge>
        );
    }

    return (
        <Link
            href={`/courses/${offering}/questions/${question.question_id}/edit`}
            className="underline"
        >
            Edit as new revision
        </Link>
    );
}

export function QuestionRevisions({ offering, questions }: {
    offering: string;
    questions: BankQuestion[];
}) {
    const groups = byTopic(questions);

    return (
        <section aria-labelledby="browse-title">
            <h2 id="browse-title" className="text-xl font-semibold">
                Browse latest revisions
            </h2>
            {!questions.length && <p>No questions match these filters.</p>}
            {Object.entries(groups).map(([topic, entries]) => (
                <section key={topic} className="mt-5">
                    <h3 className="text-lg font-semibold">{topic}</h3>
                    {entries.map((question) => (
                        <article key={question.id} className="space-y-2 border-b py-4">
                            <p className="text-sm font-medium text-muted-foreground">
                                {question.kind} · revision {question.revision}
                            </p>
                            <p className="whitespace-pre-wrap">
                                <PromptText text={question.prompt} />
                            </p>
                            <div className="flex flex-wrap items-center gap-5">
                                <Link
                                    href={`/courses/${offering}/questions/${question.question_id}`}
                                    className="underline"
                                >
                                    Preview
                                </Link>
                                <RevisionAction offering={offering} question={question} />
                            </div>
                        </article>
                    ))}
                </section>
            ))}
        </section>
    );
}
