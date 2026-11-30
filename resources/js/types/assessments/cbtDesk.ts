import type { BankQuestion, QuestionFormValues } from '@/components/assessments/contracts';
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
    detail: string;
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
    defaults: {
        durationSeconds: number;
        maxAttempts: number;
        opensAt: string;
        closesAt: string;
    };
    routes: {
        page: string;
        courses: string;
        items: string;
        blueprint: string;
        questions: string;
        examinations: string;
    };
}

export interface CbtBankQuestion {
    id: string;
    revision: number;
    kind: string;
    prompt: string;
    values: QuestionFormValues;
    update: string;
}

export interface CbtBankDetail {
    id: string;
    topic: string;
    course: string;
    courseId: string;
    questions: CbtBankQuestion[];
}

export interface CbtBlueprint {
    item: string;
    title: string;
    maximum: string;
    questions: BankQuestion[];
    topics: {
        id: string;
        topic: string;
    }[];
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
    state: string;
    release: string;
    policy: Record<string, boolean>;
    candidates: number;
    accommodations: number;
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