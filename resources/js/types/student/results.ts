/**
 * The learner's results sheet contract. `app/Services/Student/StudentResults::build()` is the only
 * producer, and every string here is a figure the examination officer has already published.
 *
 * A tile or a session that has no backed input renders `—` rather than a guess: the screen never
 * invents a grade point, a unit or a rank.
 */

/** One figure on the standing band, in the prototype's order: GPA, units registered, units earned, class position. */
export type StudentResultTile = {
    label: string;
    /** Formatted by the server (`4.12`, `12`, `—`). The page never re-derives a number. */
    value: string;
    /** What the figure is measured against, or why it is absent. */
    hint: string;
};

/**
 * One released score. The key names and their order are pinned by
 * `tests/Feature/Student/StudentResultsTest.php`.
 */
export type StudentResultsRow = {
    id: string;
    code: string;
    title: string;
    ca: string | null;
    mid: string | null;
    final: string | null;
    total: string | null;
    grade: string;
};

/** One earlier academic session the learner has released scores in, newest session first. */
export type StudentSessionRow = {
    /** The calendar's own label, e.g. `2024/2025`. */
    session: string;
    /** `6 courses`, spelled by the server. */
    courses: string;
    /** `18 units earned`, spelled by the server. */
    units: string;
    /** Credit-weighted grade point average for that session, or `—`. */
    gpa: string;
};

/**
 * One assessment arm of the grading policy the learner's own published grades were computed under.
 * The percentages are read from the frozen policy, never from the copy on the page.
 */
export type StudentPolicyRow = {
    /** `Continuous assessment`, `Mid-term`, `Final examination`. */
    arm: string;
    /** Two-decimal weight as stored, e.g. `30.00`. The page renders the whole number it carries. */
    weight: string;
    /** The qualifier the prototype carries for that arm, or an empty string when there is none. */
    note: string;
};

/** Payload for the learner's results screen. */
export type StudentResultsData = {
    description: string;
    tiles: StudentResultTile[];
    /** Released rows, and the count of the learner's results still waiting for publication. */
    released: number;
    pending: number;
    rows: StudentResultsRow[];
    history: StudentSessionRow[];
    policy: StudentPolicyRow[];
    /** The result sheet export, or `null` while nothing has been released to download. */
    sheet: string | null;
    /** Where to raise a query, or `null` when the portal has no inbox for the learner to reach. */
    queryHref: string | null;
};
