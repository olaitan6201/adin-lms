export const itemKinds = ['assignment', 'exam', 'manual', 'attendance', 'continuous'] as const;
export type ItemKind = (typeof itemKinds)[number];
export type AttemptState = 'active' | 'submitted' | 'awaiting_review' | 'marked';
export const questionKinds = [
    'mcq',
    'true_false',
    'gap_fill',
    'matching',
    'short_answer',
    'essay',
    'practical',
    'programming',
] as const;

export function acceptsDirectScores(kind: ItemKind): boolean {
    return kind === 'manual' || kind === 'attendance' || kind === 'continuous';
}

/** The kinds whose accepted answer is one of the authored choices. */
export function hasAnswerChoice(kind: QuestionKind): boolean {
    return kind === 'mcq';
}

/** The kinds the server marks from an accepted answer rather than from a marker. */
export function isObjectiveKind(kind: QuestionKind): boolean {
    return kind === 'mcq' || kind === 'true_false' || kind === 'gap_fill' || kind === 'matching';
}

/** The kinds marked by hand against a marking guide and a keyword list. */
export function isProseKind(kind: QuestionKind): boolean {
    return kind === 'short_answer' || kind === 'essay' || kind === 'programming' || kind === 'practical';
}

export type QuestionKind = (typeof questionKinds)[number];
export type BankQuestion = {
    id: string;
    question_id: string;
    topic: string;
    kind: QuestionKind;
    prompt: string;
    revision: number;
    /** Whether a scheduled sitting draws on this question's bank, which closes it to revision. */
    frozen: boolean;
};

/** One authored matching row: the prompt side and the answer it pairs with. */
export type MatchingPair = {
    left: string;
    right: string;
};

/** The accepted answers for one `{{a}}` marker, held positionally on the wire. */
export type GapAnswerList = string[];

/** One stored marker and its accepted answers, as the marking key hands them back. */
export type GapSlot = {
    slot: string;
    accepted: string[];
};

/**
 * The flat authoring payload for both desks.
 *
 * A store carries exactly one of `topic` (the bank is created) or `bank` (the question joins a bank
 * that exists), plus `course` when the bank is created. A revision carries neither: it neither moves
 * a question nor renames a bank. Kind-conditional keys are optional because a question of another
 * kind does not send them.
 */
export type QuestionFormValues = {
    course?: string;
    bank?: string;
    topic?: string;
    kind: QuestionKind;
    prompt: string;
    options?: string[];
    accepted?: string;
    gaps?: GapAnswerList[];
    matching?: MatchingPair[];
    guide?: string;
    keywords?: string[];
};
export type MatchingItem = {
    id: string;
    label: string;
};
export type QuestionDetail = QuestionFormValues & {
    id: string;
    question_id: string;
    revision: number;
    topic: string;
    /** Whether a scheduled sitting fixes this question's bank, which closes it to revision. */
    frozen: boolean;
    marking_key: {
        accepted?: string[];
        guide?: string;
        keywords?: string[];
        gaps?: GapSlot[];
        matching?: {
            left: MatchingItem[];
            right: MatchingItem[];
            pairs: Record<string, string>;
        };
    };
    history: {
        id: string;
        revision: number;
        prompt: string;
    }[];
};
