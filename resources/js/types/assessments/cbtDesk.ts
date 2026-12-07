import type { QuestionFormValues } from '@/components/assessments/contracts';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { LogEntry } from './cbt';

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

export interface CbtLogEntry extends LogEntry {
    exam: string | null;
}

export interface CbtBank {
    id: string;
    topic: string;
    course: string;
    courseTitle: string;
    questions: number;
    types: string;
    access: 'open' | 'restricted';
    /** Scheduled sittings that draw on this bank. Above zero, the bank is frozen. */
    sittings: number;
    detail: string | null;
}

export interface CbtExam {
    id: string;
    title: string;
    course: string;
    date: string;
    duration: string;
    candidates: number;
    attempts: number;
    state: 'scheduled' | 'open' | 'closed';
    release: string;
    accommodations: number;
    draws: number;
    shuffle: boolean;
    guard: boolean;
    conditions: string;
    detail: string;
}

export interface CbtDeskData {
    banks: CbtBank[];
    exams: CbtExam[];
    log: CbtLogEntry[];
    counts: {
        banks: number;
        exams: number;
        accommodations: number;
    };
    capabilities: {
        author: boolean;
    };
    defaults: {
        durationSeconds: number;
        /**
         * The suggested window. The drawer shows it on the reader's own clock and posts an ISO instant,
         * so the server has to send one; a wall time without an offset arrives as local time.
         */
        opensAt: string;
        closesAt: string;
    };
    routes: {
        page: string;
        courses: string;
        /** GET ?q= — the offerings this lecturer delivers, as the `{options}` envelope. */
        offerings: string;
        /** GET ?q=&offering= — the examination items of one offering that have no sitting yet. */
        items: string;
        /** GET ?q=&offering= — the banks of one offering's course, as the `{options}` envelope. */
        banks: string;
        blueprint: string;
        questions: string;
        examinations: string;
        /** Multipart upload endpoint for a figure attached to a question text. */
        figures: string;
        /** POST ?from_bank, offering, title? — duplicates a bank's questions into a new bank. */
        copyBank: string;
        /** POST ?from_exam, item? — the timing and order a previous sitting was scheduled with. */
        copyConfig: string;
    };
}

/** The answer every scoped desk lookup gives. */
export interface CbtChoices {
    options: ReferenceOption[];
}

export interface CbtDeskProps extends CbtDeskData {
    title: string;
    description: string;
    sections: [string, string, string];
    courses?: ReferenceOption[];
    /** Course workspace that opened this desk; absent on a desk reached from the rail. */
    workspace?: string | null;
}

/** What the lecturer desk controller sends: the shared desk payload plus the scoped course options. */
export interface LecturerCbtData extends CbtDeskData {
    courses?: ReferenceOption[];
    workspace?: string | null;
}

/** A banked question a reader may revise: the desk hands the answer fields only to that reader, and withholds
 *  them from a bank a scheduled sitting draws on. */
export type CbtEditableQuestion = CbtBankQuestion & { values: QuestionFormValues; update: string };

export function editableQuestion(question: CbtBankQuestion): question is CbtEditableQuestion {
    return question.values !== null && question.update !== null;
}

export interface CbtBankQuestion {
    id: string;
    revision: number;
    kind: string;
    prompt: string;
    values: QuestionFormValues | null;
    update: string | null;
}

export interface CbtBankDetail {
    id: string;
    topic: string;
    course: string;
    courseId: string;
    sittings: number;
    questions: CbtBankQuestion[];
}

/** One bank the item's course holds, and what a draw from it can yield. */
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
 * What the configuration copy answers with. The keys are the controller's wire names: a previous
 * sitting reports the length of its window rather than its times, so the drawer can keep the Opens
 * value the lecturer chose.
 */
export interface CbtCopiedConfig {
    item: string;
    window_seconds: number;
    duration_seconds: number;
    shuffle_choices: boolean;
    shuffle_questions: boolean;
}

export interface CbtExamDetail {
    id: string;
    title: string;
    course: string;
    maximum: string;
    opensAt: string;
    closesAt: string;
    duration: string;
    maxAttempts: number;
    shuffle: boolean;
    timed: boolean;
    draws: number;
    state: string;
    release: string;
    policy: Record<string, boolean>;
    candidates: number;
    accommodations: number;
    sections: CbtBlueprintSection[];
    slots: {
        id: string;
        kind: string;
        question: string;
        points: string;
    }[];
    attempts: {
        id: string;
        student: string;
        matric: string;
        ordinal: number;
        started: string;
        state: string;
    }[];
}

/** One blueprint section: the bank it draws from, the items and marks it carries and the kinds it holds. */
export interface CbtBlueprintSection {
    section: string;
    items: number;
    marks: string;
    types: string;
}