import { Card, CardContent } from '@/components/ui/card';
import type { ReactNode } from 'react';
import type { QuestionDetail } from '@/components/assessments/contracts';
import { gapOrdinal } from './gapMarkers';
import { PromptText } from './PromptText';

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="min-w-0 space-y-3">
            <h3 className="font-semibold">{title}</h3>
            {children}
        </section>
    );
}

/** What a reader with the right to see the answer is shown for one question. */
export function QuestionPreviewView({ question }: { question: QuestionDetail }) {
    const key = question.marking_key;
    const matching = key.matching;
    const choices = question.options ?? [];
    const keywords = question.keywords ?? key.keywords ?? [];

    return (
        <Card>
            <CardContent className="space-y-4">
                <header>
                    <p className="text-sm font-medium text-muted-foreground">
                        {question.topic} · revision {question.revision}
                    </p>
                    <h2 className="text-2xl font-semibold">
                        <PromptText text={question.prompt} />
                    </h2>
                </header>
                {choices.length > 0 && (
                    <Section title="Choices">
                        <ul className="list-disc pl-5">
                            {choices.map((choice) => (
                                <li key={choice}>{choice}</li>
                            ))}
                        </ul>
                    </Section>
                )}
                {question.accepted && (
                    <Section title="Accepted answer">
                        <p className="whitespace-pre-wrap">{question.accepted}</p>
                    </Section>
                )}
                {key.gaps && key.gaps.length > 0 && (
                    <Section title="Accepted answers for each gap">
                        <ul className="list-disc pl-5">
                            {key.gaps.map((gap) => (
                                <li key={gap.slot}>
                                    Gap {gapOrdinal(gap.slot)} · {gap.accepted.join(', ')}
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}
                {matching && (
                    <Section title="Correct pairs">
                        <ul className="list-disc pl-5">
                            {Object.entries(matching.pairs).map(([left, right]) => (
                                <li key={left}>
                                    {matching.left.find((item) => item.id === left)?.label} →{' '}
                                    {matching.right.find((item) => item.id === right)?.label}
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}
                {(question.guide ?? key.guide) && (
                    <Section title="Marking guide">
                        <p className="whitespace-pre-wrap">{question.guide ?? key.guide}</p>
                    </Section>
                )}
                {keywords.length > 0 && (
                    <Section title="Keywords">
                        <ul className="flex flex-wrap gap-2">
                            {keywords.map((keyword) => (
                                <li key={keyword} className="chip">
                                    {keyword}
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}
                <Section title="Revision history">
                    <ul className="list-disc pl-5">
                        {question.history.map((version) => (
                            <li key={version.id}>
                                Revision {version.revision}: <PromptText text={version.prompt} />
                            </li>
                        ))}
                    </ul>
                </Section>
            </CardContent>
        </Card>
    );
}
