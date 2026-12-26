import type { QuestionFormValues } from '@/components/assessments/contracts';

/**
 * The question-bank contract: what a bank holds, what one of its questions carries and what the scoped lookups
 * answer when the desk is composing a paper from them.
 *
 * These are the shapes of the bank endpoints rather than of the desk page, so they travel together and a reader
 * of the desk payload does not have to hold them as well.
 */
export const questionKindLabels: Record<string, string> = {
    mcq: 'MCQ',
    true_false: 'True/False',
    gap_fill: 'Gap-fill',
    matching: 'Matching',
    short_answer: 'Short answer',
    essay: 'Essay',
    programming: 'Programming',
    practical: 'Practical',
};

export interface CbtBank {
    id: string;
    topic: string;
    course: string;
    courseTitle: string;
    questions: number;
    types: string;
    access: 'open' | 'restricted';
    /** Scheduled papers that carry a question of this bank. Above zero, the bank is frozen. */
    sittings: number;
    detail: string | null;
}

export interface CbtBankQuestion {
    id: string;
    revision: number;
    kind: string;
    prompt: string;
    values: QuestionFormValues | null;
    update: string | null;
}

/** A banked question a reader may revise: the desk hands the answer fields only to that reader, and withholds
 *  them from a bank whose questions a scheduled paper carries. */
export type CbtEditableQuestion = CbtBankQuestion & { values: QuestionFormValues; update: string };

export function editableQuestion(question: CbtBankQuestion): question is CbtEditableQuestion {
    return question.values !== null && question.update !== null;
}

export interface CbtBankDetail {
    id: string;
    topic: string;
    course: string;
    courseId: string;
    sittings: number;
    questions: CbtBankQuestion[];
}

/** One bank the item's course holds, and what it can contribute to a paper. */
export interface CbtBlueprintBank {
    id: string;
    title: string;
    items: number;
    types: string;
}

export interface CbtBlueprint {
    item: string;
    title: string;
    maximum: string;
    banks: CbtBlueprintBank[];
}

/** What the bank copy answers with: the new row of the target course, or null when it is not listed. */
export interface CbtCopiedBank {
    bank: CbtBlueprintBank | null;
}

/**
 * One question a chosen bank holds on the chosen course, newest revision. `bank` is the topic the
 * question came from and `bankId` the record of it, which is how the paper groups its questions by bank.
 */
export interface CbtPaperQuestion {
    id: string;
    prompt: string;
    kind: string;
    bank: string;
    bankId: string;
}

/** What the paper lookup answers with. The list is capped, and `truncated` says that it was. */
export interface CbtPaper {
    questions: CbtPaperQuestion[];
    truncated?: boolean;
}
