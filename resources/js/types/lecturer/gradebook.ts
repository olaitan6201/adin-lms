import type { GradebookHistoryEntry, GradebookRelease } from '@/types/assessments/gradebookDesk';

/** The prototype's four score-sheet states, mapped from App\Enums\Assessment\ResultState. */
export type LecturerGradebookStage = 'awaiting' | 'entered' | 'moderation' | 'approved' | 'published';

export type LecturerGradebookStageTone = 'emerald' | 'sky' | 'amber' | 'slate';

export type LecturerGradebookCourse = {
    id: string;
    code: string;
    label: string;
    title: string;
    reference: string;
    session: string;
    semester: string;
};

export type LecturerGradebookColumn = {
    id: string;
    title: string;
    short: string;
    maximum: string;
    /** False when the mark arrives from a submission or script, not direct entry. */
    direct: boolean;
    /** Score endpoint for this item; null when the lecturer may not record it here. */
    score: string | null;
};

export type LecturerGradebookMark = {
    item: string;
    points: string;
    value: string;
    editable: boolean;
};

export type LecturerGradebookRow = {
    id: string;
    student: string;
    matric: string;
    marks: LecturerGradebookMark[];
    total: string | null;
    grade: string | null;
    stage: LecturerGradebookStage;
    stageLabel: string;
    stageTone: LecturerGradebookStageTone;
    evidence: string | null;
    /** Compute endpoint for a fully marked row that has no current result yet. */
    compute: string | null;
};

export type LecturerGradebookSheet = {
    subtitle: string;
    /** The CSV header shared with the import, so a downloaded sheet uploads back unchanged. */
    headings: string[];
    columns: LecturerGradebookColumn[];
    rows: LecturerGradebookRow[];
    counts: Record<LecturerGradebookStage, number>;
};

export type LecturerGradebookCriterion = {
    title: string;
    marks: string;
    levels: string;
};

/** One of the five components, with the percentage fixed for it and the course records that share it. */
export type LecturerGradebookComponent = {
    key: string;
    title: string;
    enabled: boolean;
    /** The component's percentage; '0' when the course does not assess it. */
    weight: string;
    members: { title: string; maximum: string }[];
    criteria: LecturerGradebookCriterion[];
};

export type LecturerGradebookBoundary = {
    grade: string;
    range: string;
    /** The band's position on this policy's scale, as the prototype lists grade points. */
    points: string;
};

export type LecturerGradebookPolicy = {
    version: string;
    rounding: string;
    total: string;
    components: LecturerGradebookComponent[];
    boundaries: LecturerGradebookBoundary[];
    /** One entry per admission set the policy is pinned to; empty for a single-scale policy. */
    sets: {
        id: string;
        code: string;
        label: string;
        version: number | null;
        bands: LecturerGradebookBoundary[];
    }[];
};

export type LecturerGradebookCapabilities = {
    mark: boolean;
    publish: boolean;
};

export type LecturerGradebookComponentPreset = {
    key: string;
    title: string;
    weight: string;
    /** The highest percentage allowed, or null when the component is bounded below instead. */
    ceiling: string | null;
    /** The lowest percentage allowed, or null when the component is capped instead. */
    floor: string | null;
    /** The assignment records on the course that this component's percentage is shared between. */
    members: { title: string; maximum: string }[];
};

/** The five components a lecturer enables, with the officer-owned scale each admission set is graded on. */
export type LecturerGradebookSetup = {
    components: LecturerGradebookComponentPreset[];
    boundaries: LecturerGradebookBoundary[];
    sets: {
        id: string;
        code: string;
        label: string;
        version: number | null;
        bands: LecturerGradebookBoundary[];
    }[];
    /** Reasons the gradebook cannot be set yet, such as a set without a saved scale. */
    blockers: string[];
};

export type LecturerGradebookRoutes = {
    save: string;
    import: string;
    /** Activation endpoint while no gradebook exists; null once one is recorded. */
    activate: string | null;
};

export type LecturerGradebookData = {
    course: LecturerGradebookCourse;
    sheet: LecturerGradebookSheet;
    policy: LecturerGradebookPolicy | null;
    history: GradebookHistoryEntry[];
    release: GradebookRelease | null;
    setup: LecturerGradebookSetup | null;
    capabilities: LecturerGradebookCapabilities;
    routes: LecturerGradebookRoutes;
    /** Course workspace that opened this desk. */
    workspace: string | null;
    flash: string | null;
};
