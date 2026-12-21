import type { OriginalitySummary } from './originality';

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

/**
 * An assignment item the desk's creation door made and nobody has configured yet: it has a title and a
 * maximum, and nothing else. The numbers arrive already formatted for reading, so a screen never prints
 * the raw stored decimal.
 */
export interface PendingAssignmentItem {
    id: string;
    title: string;
    maximum: string;
    /** The component share the item carries at the desk today, without the percent sign. */
    weight: string;
    /** Route `assessment.assignment.create`: the settings write this row opens. */
    settings: string;
    /** Course code, carried only by the institution-wide desk. */
    course?: string;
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

/**
 * The similarity standing of one hand-in lives in `types/assessments/originality`, beside the rest of the
 * integrity wire shapes. A queue row carries it, or nothing at all when the version has never been checked.
 */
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
    /** The similarity standing on this version, or null when it has never been checked. */
    originality: OriginalitySummary | null;
    /** Same-origin URL of the marker's matched-pairs report. The desk carries it only for the course's
     * teacher, so an officer who records a mark here is shown the standing without a door they cannot open. */
    originalityUrl: string | null;
    maximum: number;
    rubric: RubricCriterion[];
    mark: string;
    returned: boolean;
    return: string;
    returnMarkedScript: boolean;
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

/**
 * What the settings drawer opens: an item the door made and has no settings yet, or an assignment whose
 * settings are already on the record.
 */
export type AssignmentSettingsTarget = DeskAssignment | PendingAssignmentItem;

export interface AssignmentDeskData {
    assignments: DeskAssignment[];
    /** Items created by the door that are waiting for their settings and rubric. */
    pending: PendingAssignmentItem[];
    queue: DeskSubmission[];
    awaiting: number;
    defaults: AssignmentDefaults;
    formats: string[];
    /**
     * The creation door's write: `courses.assignments.items.store` on the course desk and
     * `admin.assignments.items.store` on the officer desk.
     */
    itemStore: string;
    /** Scoped course lookup for the officer door, absent where the route already names the offering. */
    offeringLookup?: string | null;
    filterLookup: string;
    /** Course workspace for this offering; null on desks that are not offering-scoped. */
    workspace?: string | null;
}
