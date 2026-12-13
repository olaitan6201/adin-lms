/** One metric tile. `change` arrives pre-signed because the trend glyph carries no direction. */
export type StudentOverviewTile = {
    id: string;
    label: string;
    value: string | null;
    change: string | null;
    changeTone: 'up' | 'down' | null;
    changeLabel: string | null;
    icon: string;
};

/** One measured figure in the Continue learning strip; the server owns every string. */
export type StudentStudyFigure = { label: string; value: string; hint: string };

/** The lesson the learner was last in. Null means there is nothing to resume. */
export type StudentContinueLearning = {
    code: string;
    title: string;
    summary: string;
    progress: number;
    href: string;
    /** Null means the offline destination is unavailable, so the control is not rendered. */
    offlineHref: string | null;
    figures: StudentStudyFigure[];
};

/** One scheduled class, deadline or examination window inside the computed window. */
export type StudentUpcomingItem = {
    id: string;
    when: string;
    iso: string;
    today: boolean;
    title: string;
    meta: string;
};

/** One registered offering with the learner's own lesson progress. */
export type StudentCourseRow = {
    id: string;
    code: string;
    title: string;
    progress: number;
    lessonsCompleted: number;
    lessonsTotal: number;
    href: string;
};

/** One assignment with no submission from this learner. */
export type StudentPendingRow = {
    id: string;
    title: string;
    code: string;
    due: string;
    state: string;
    tone: 'amber' | 'slate' | 'sky';
    href: string;
};

/**
 * One published revision. `ca` and `mid` are null when the published revision has no input of the
 * kinds that feed that column, so the page renders its own absence style.
 */
export type StudentResultRow = {
    id: string;
    code: string;
    title: string;
    ca: string | null;
    mid: string | null;
    total: string;
    grade: string;
};

/** One announcement published to the cohort or the learner's offerings. */
export type StudentNoticeRow = { id: string; title: string; meta: string; time: string };

export type StudentOverviewData = {
    greeting: string;
    description: string;
    resume: { label: string; href: string } | null;
    downloadsHref: string | null;
    tiles: StudentOverviewTile[];
    study: StudentContinueLearning | null;
    upcoming: StudentUpcomingItem[];
    upcomingSubtitle: string;
    /** The agenda's own window, spelled by the server: the list and its empty state promise the same span. */
    upcomingHorizon: string;
    courses: StudentCourseRow[];
    coursesSubtitle: string;
    coursesHref: string | null;
    pending: StudentPendingRow[];
    pendingCount: number;
    results: StudentResultRow[];
    notices: StudentNoticeRow[];
};
