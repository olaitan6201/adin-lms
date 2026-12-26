import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { CbtBank } from './cbtBank';
import type { LogEntry } from './cbt';

/**
 * What the cbt desk is served: the page payload, the scheduled paper rows and the detail a sitting drawer reads.
 *
 * The bank and paper-picking shapes live in `cbtBank.ts` beside the endpoints that answer them.
 */
export interface CbtLogEntry extends LogEntry {
    exam: string | null;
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
    questions: number;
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
        /**
         * GET ?q=&offering= or ?q=&course= — the banks of that course, as the `{options}` envelope.
         * A reference the lookup does not know answers an empty list.
         */
        banks: string;
        blueprint: string;
        /** GET ?offering=&banks[]= — the questions of those banks that belong to the offering's course. */
        paper: string;
        questions: string;
        examinations: string;
        /** Multipart upload endpoint for a figure attached to a question text. */
        figures: string;
        /** POST ?from_bank, course, title — duplicates a same-course bank's questions into a new bank. */
        copyBank: string;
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
    shuffleQuestions: boolean;
    timed: boolean;
    questions: number;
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

/** One blueprint section: the bank its questions came from, the items and marks they carry and the kinds they are. */
export interface CbtBlueprintSection {
    section: string;
    items: number;
    marks: string;
    types: string;
}
