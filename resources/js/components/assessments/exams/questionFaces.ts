import type { QuestionKind } from '@/components/assessments/contracts';

type Face = {
    label: string;
    tone: string;
};

/**
 * How each kind is named on the paper, with the tone the prototype gives it.
 *
 * The wire values are the server's snake_case kinds; these words are display copy over that closed set,
 * so a kind this page has never seen cannot be labelled with a sentence the desk did not choose.
 */
const faces: Record<QuestionKind, Face> = {
    mcq: { label: 'MCQ', tone: 'sky' },
    true_false: { label: 'True/False', tone: 'slate' },
    gap_fill: { label: 'Gap-fill', tone: 'slate' },
    matching: { label: 'Matching', tone: 'slate' },
    short_answer: { label: 'Short answer', tone: 'amber' },
    essay: { label: 'Essay', tone: 'amber' },
    programming: { label: 'Programming', tone: 'slate' },
    practical: { label: 'Practical', tone: 'slate' },
};

export function questionFace(kind: QuestionKind): Face {
    return faces[kind];
}

/** The kind's display word, or the value itself when the blueprint row carries no kind to name. */
export function kindLabel(kind: string): string {
    return kind in faces ? faces[kind as QuestionKind].label : kind;
}

/** A blueprint section's kinds, said the way the desk says them. */
export function kindsLabel(kinds: string): string {
    return kinds.split(', ').map(kindLabel).join(', ');
}

/** The marks the lecturer gave this question, said as marks rather than as points. */
export function marksLabel(marks: string): string {
    return marks === '1' ? '1 mark' : `${marks} marks`;
}
