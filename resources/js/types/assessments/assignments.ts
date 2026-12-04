export interface Assignment {
    id: string;
    title: string;
    course: string;
    due: string;
    state: string;
    submissions: number;
    total: number;
    late: number;
    marked: number;
    settings?: Record<string, string>;
    instructions?: string;
    attachments?: string;
    shortTitle?: string;
}

export interface Submission {
    id: string;
    student: string;
    matric: string;
    assignmentId: string;
    submitted: string;
    status: string;
    late: boolean;
    score: number | null;
    feedback?: string | null;
    marks?: number[];
    file?: string;
    size?: string;
}

export interface MarkingGuide {
    scriptPreview: string;
    rubric: string[];
    maximum: number[];
}

export type AssignmentDraft = Pick<Assignment, 'title' | 'course' | 'due' | 'settings' | 'instructions' | 'attachments'>;

export type Receipt = {
    issuedAt: number;
    number: string;
    file: string;
    size: string;
    time: string;
    note: string;
};

export type Feedback = {
    excerpt: string;
    score: number;
    text: string;
};

export interface StudentRevision {
    receipt: Receipt;
    feedback?: Feedback;
}

export interface StudentWork {
    assignment: WindowedAssignment;
    current?: StudentRevision;
    previous: StudentRevision[];
}

export interface WindowedAssignment extends Assignment {
    opensAt: number;
    closesAt: number;
}

export interface RubricLevel {
    id: string;
    label: string;
    points: number;
    description?: string;
}

export interface RubricCriterion {
    id: string;
    title: string;
    description?: string;
    levels: RubricLevel[];
}

export interface DeskAssignment extends Assignment {
    opensAt: string;
    dueAt: string;
    closesAt: string;
    formats: string[];
    maxBytes: number;
    editable: boolean;
    groupWork: boolean;
    allowLate: boolean;
    /** Percent of the item maximum deducted from late work; zero when late work is refused. */
    latePenalty: number;
    issueReceipt: boolean;
    returnMarkedScript: boolean;
    allowCommentThread: boolean;
    showRubricBeforeSubmission: boolean;
    maximum: number;
    rubric: RubricCriterion[];
    update: string;
}

export interface DeskSubmission extends Submission {
    attempt: number;
    attempts: number;
    receipt: boolean;
    /** Percent of the item maximum deducted because this version arrived late; zero when on time. */
    latePenalty: number;
    /** The typed answer stored with the version, shown beside any attached script. */
    body: string | null;
    fileId: string | null;
    download: string | null;
    maximum: number;
    rubric: RubricCriterion[];
    mark: string;
}

export interface AssignmentDefaults {
    formats: string[];
    maxBytes: number;
    editable: boolean;
    groupWork: boolean;
    allowLate: boolean;
    latePenalty: number;
    issueReceipt: boolean;
    returnMarkedScript: boolean;
    allowCommentThread: boolean;
    showRubricBeforeSubmission: boolean;
    opensAt: string;
    closesAt: string;
}

export interface AssignmentDeskData {
    assignments: DeskAssignment[];
    queue: DeskSubmission[];
    awaiting: number;
    defaults: AssignmentDefaults;
    formats: string[];
    itemLookup: string;
    filterLookup: string;
    store: string;
    /** Course workspace for this offering; null on desks that are not offering-scoped. */
    workspace?: string | null;
}
