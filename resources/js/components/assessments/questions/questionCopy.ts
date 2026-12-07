import type { QuestionKind } from '@/components/assessments/contracts';

/** The kinds grouped by what does the marking, which is the distinction a lecturer reasons about. */
export const kindGroups: { heading: string; kinds: { value: QuestionKind; label: string }[] }[] = [
    {
        heading: 'Marked automatically',
        kinds: [
            { value: 'mcq', label: 'Multiple choice' },
            { value: 'true_false', label: 'True or false' },
            { value: 'gap_fill', label: 'Fill the gap' },
            { value: 'matching', label: 'Matching' },
        ],
    },
    {
        heading: 'Marked by a person',
        kinds: [
            { value: 'short_answer', label: 'Short answer' },
            { value: 'essay', label: 'Essay' },
            { value: 'programming', label: 'Programming' },
            { value: 'practical', label: 'Practical' },
        ],
    },
];

/** One line under the type select that names the consequence of the choice. */
export const kindHints: Record<QuestionKind, string> = {
    mcq: 'The candidate picks one answer from your list. Marked the moment they finish.',
    true_false: 'The candidate picks True or False. You write no options.',
    gap_fill: 'The candidate types into blanks you place in the question. Marked automatically, one blank at a time.',
    matching: 'The candidate pairs items in one column with matches in another. You set the correct pairs here.',
    short_answer: 'The candidate writes a few lines. A person marks it, so write a guide.',
    essay: 'The candidate writes at length. A person marks it against your guide.',
    programming: 'The candidate writes code or an answer in text. A person marks it against your guide.',
    practical: 'The candidate describes or records how they would do it. A person marks it against your guide.',
};

const plainStatement =
    'Write a statement the candidate can judge. Say it plainly — “Light is a form of energy”, not “Light is not unlike energy”. Double negatives catch people out and are the commonest cause of appeals.';

const placeBlanks =
    'Place the cursor where a blank belongs and press Insert gap. Then press the blank itself to list the answers it accepts — one dialog per gap. You can add a picture with Insert picture.';

/** The line under the question field, which only two kinds need. */
export const questionHints: Partial<Record<QuestionKind, string>> = {
    gap_fill: placeBlanks,
    true_false: plainStatement,
};

export const questionPlaceholder = 'Write the question the candidate sees.';

/** Shown when a revision changes the kind, because the answer fields the author filled are dropped. */
export function kindChangeNote(from: QuestionKind, to: QuestionKind): string {
    return `This changes the question from ${kindLabel(from)} to ${kindLabel(to)}. The answers you entered for ${kindLabel(from)} will not be saved to this revision. Papers already scheduled keep the older version.`;
}

/** Said before a revision is written, not after, because a sitting candidate is who is at stake. */
export function revisionNote(revision: number): string {
    return `Saving writes revision ${revision + 1}. Every attempt keeps the revision each question was met at, so nothing a candidate has already sat changes.`;
}

/** Said after the record is written: the author keeps the bank's name and the version the papers hold. */
export function savedNote(topic: string, revision?: number): string {
    if (revision === undefined) {
        return `Added to ${topic}. Revision 1.`;
    }

    return `Revision ${revision + 1} saved. Papers already scheduled keep the older version.`;
}

export function kindLabel(kind: QuestionKind): string {
    for (const group of kindGroups) {
        const found = group.kinds.find((option) => option.value === kind);

        if (found !== undefined) {
            return found.label;
        }
    }

    return kind;
}
