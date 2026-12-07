/**
 * The learner's published results: one row per course whose grade has been released to them.
 *
 * Scores are the strings the gradebook stores and publishes, never re-rounded here. A component the
 * frozen inputs do not carry is null and the page shows an em dash — a zero would read as a scored
 * component that was failed.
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

export type StudentResultsData = {
    /** The honest one-line summary the header prints, composed by the server from real counts. */
    description: string;
    /** Credit units registered this semester, in the institution's own units wording. */
    units: string;
    rows: StudentResultsRow[];
    /** Where a learner actually raises a query about a result. */
    queryHref: string;
};
