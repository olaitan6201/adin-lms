export type GradebookState = 'computed' | 'correction_requested' | 'approved' | 'published';

/** A learner without a computed result still occupies a stage of the workflow. */
export type GradebookStage = GradebookState | 'uncomputed';

export const gradebookStageLabels: Record<GradebookStage, string> = {
    uncomputed: 'Not computed',
    computed: 'Computed',
    correction_requested: 'Correction requested',
    approved: 'Approved',
    published: 'Published',
};

export const gradebookKindLabels: Record<string, string> = {
    assignment: 'Assignment',
    exam: 'Examination',
    manual: 'Manually recorded',
    attendance: 'Attendance',
    continuous: 'Continuous assessment',
};

export interface GradebookColumn {
    title: string;
    short: string;
    maximum: string;
}

export interface GradebookRow {
    id: string;
    student: string;
    matric: string;
    marks: string[];
    total: string | null;
    grade: string | null;
    state: GradebookState | null;
    evidence: string | null;
    sheet: string | null;
}

export interface GradebookCriterion {
    title: string;
    marks: string;
    levels: string;
}

export interface GradebookWeight {
    item: string;
    kind: string;
    weight: string;
    maximum: string;
    criteria: GradebookCriterion[];
    /** A component whose percentage has no assessment record to carry it yet. */
    reserved?: boolean;
}

export interface GradebookBoundary {
    grade: string;
    minimum: string;
}

/** One admission set's bands, when the policy was activated against set scales. */
export interface GradebookBoundarySet {
    id: string;
    code: string;
    label: string;
    version: number | null;
    bands: { grade: string; range: string; points: string }[];
}

export interface GradebookPolicyLevel {
    label: string;
    points: string;
    description: string;
}

export interface GradebookPolicyCriterion {
    title: string;
    description: string;
    levels: GradebookPolicyLevel[];
}

export interface GradebookPolicyItem {
    id: string;
    title: string;
    kind: string;
    weight: string;
    maximum: string;
    rubric: string;
    criteria: GradebookPolicyCriterion[];
}

export interface GradebookPolicyConfiguration {
    id: string;
    rounding: string;
    boundaries: { minimum: string; grade: string }[];
    items: GradebookPolicyItem[];
}

export interface GradebookPolicy {
    version: string;
    rounding: string;
    total: string;
    weights: GradebookWeight[];
    boundaries: GradebookBoundary[];
    /** Non-empty when the policy is pinned to admission sets; the boundaries then read per set. */
    sets: GradebookBoundarySet[];
    configuration: GradebookPolicyConfiguration;
}

export interface GradebookCourse {
    id: string;
    label: string;
    title: string;
    reference: string;
    session: string;
}

export interface GradebookHistoryEntry {
    when: string;
    who: string;
    change: string;
    reason: string;
}

/** Wire values of App\Enums\Assessment\GradebookReleaseState. */
export type GradebookReleaseState = 'no_learners' | 'awaiting_approval' | 'ready' | 'released';

/** The newest published version of the sheet, as recorded in gradebook_publications. */
export interface GradebookPublication {
    version: number;
    by: string;
    at: string;
    results: number;
}

export interface GradebookRelease {
    state: GradebookReleaseState;
    learners: number;
    awaiting: number;
    unreleased: number;
    published: GradebookPublication | null;
}

export interface GradebookCounts {
    learners: number;
    uncomputed: number;
    computed: number;
    correction_requested: number;
    approved: number;
    published: number;
}

export interface GradebookDeskData {
    course: GradebookCourse | null;
    policy: GradebookPolicy | null;
    columns: GradebookColumn[];
    rows: GradebookRow[];
    counts: GradebookCounts;
    history: GradebookHistoryEntry[];
    release: GradebookRelease | null;
    flash: string | null;
    routes: {
        page: string;
        offerings: string;
        publish: string | null;
        activate: string | null;
    };
}
