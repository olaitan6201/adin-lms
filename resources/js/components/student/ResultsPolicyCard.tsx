import { Section } from '@/components/overview/AdminOverviewSection';
import { ResultsQuery } from '@/components/student/ResultsQuery';
import { Icon } from '@/components/icons/Icon';
import type { StudentPolicyRow } from '@/types/student/results';

const TITLE = 'How these numbers were produced';
const SUBTITLE = 'The policy behind your score sheet';
/** The platform's own release rule: the one bullet the grading policy does not carry. */
const RELEASE_RULE = 'Scores appear here only after an authorised officer publishes them.';

/** Weights are stored at two decimals; the sentence reads the figure the row actually carries. */
function weightFigure(weight: string): string {
    const value = Number(weight);

    return Number.isFinite(value) ? String(value) : weight;
}

/** One full stop at the end, whatever punctuation the sent wording already holds. */
function ended(text: string): string {
    return `${text.replace(/[.\s]+$/, '')}.`;
}

/**
 * One arm of the policy as a sentence: the arm, the weight the policy actually holds, and the qualifier the
 * server wrote for it. With no figure to state, the dash is the honest answer.
 */
function policySentence(row: StudentPolicyRow): string {
    const counts = `${row.arm} counts for ${weightFigure(row.weight)} percent`;
    const qualifier = row.note.trim();

    return ended(qualifier === '' ? counts : `${counts} ${qualifier}`);
}

function policyBullet(sentence: string) {
    return (
        <li
            key={sentence}
            className="flex gap-2.5 text-[13px] leading-relaxed text-ink-600"
        >
            <span className="mt-0.5 shrink-0 text-brand-600">
                <Icon name="check" className="h-4 w-4" />
            </span>
            {sentence}
        </li>
    );
}

/**
 * The policy behind the sheet, in the learner's own words and the school's own numbers. With no arms on
 * file the card states the release rule alone rather than borrowing the prototype's illustrative weights.
 */
export function ResultsPolicyCard({ href, policy }: { href: string | null; policy: readonly StudentPolicyRow[] }) {
    const sentences = [...policy.map(policySentence), RELEASE_RULE];

    return (
        <Section
            subtitle={SUBTITLE}
            title={TITLE}
        >
            <ul className="space-y-2.5">
                {sentences.map(policyBullet)}
            </ul>
            {href !== null && <ResultsQuery href={href} />}
        </Section>
    );
}
