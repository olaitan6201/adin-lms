/**
 * The shapes `app/Services/Integrity` puts on the wire for assignment originality.
 *
 * Keys are mirrored exactly as the server writes them, camelCase and otherwise: a screen renders the server's
 * sentences and never re-derives a label, a tone or a verdict of its own.
 */

/**
 * The similarity standing a marking-queue row carries, from `OriginalityDeskReads::summaries()`.
 *
 * The words are the server's: `stateLabel` and `tone` arrive ready to render, and `checked` is what tells a
 * screen whether `score` is a figure a marker may act on. Absent on a row that has never been checked.
 */
export interface OriginalitySummary {
    state: string;
    stateLabel: string;
    tone: string;
    score: number | null;
    checked: boolean;
}

/**
 * One matched pair in a report. The other hand-in is named only by its submission-version id, which the
 * server withholds from display on purpose — a screen shows "another hand-in in this assignment", never this.
 */
export interface OriginalityMatch {
    version: string;
    score: number | null;
    kind: string;
    phrases: string[];
    sharedWords: number | null;
}

/** How the engine treated one attached file, with the server's own sentence saying so. */
export interface OriginalityFile {
    name: string;
    bytes: number;
    mode: string;
    reading: string;
}

/** The cohort the comparison actually ran over, so a marker can see what the score was measured against. */
export interface OriginalityCohort {
    members: number;
    unmeasured: number;
    skipped: number;
}

/** `OriginalityDeskReads::show()` — the whole matched-pairs report for one hand-in. */
export interface OriginalityReport {
    version: string;
    state: string;
    stateLabel: string;
    tone: string;
    score: number | null;
    checkedAt: string | null;
    engine: string | null;
    coverage: string;
    limitation: string | null;
    note: string | null;
    aiScreening: string;
    files: OriginalityFile[];
    cohort: OriginalityCohort;
    matches: OriginalityMatch[];
    reading: string;
}

/**
 * What the learner is told about originality checking at hand-in, from
 * `App\Services\Integrity\OriginalityNotice::forLearner()`. Every sentence is the server's; a screen adds no
 * claim of its own and never shows a learner a score, a matched pair or another student's work.
 */
export interface OriginalityNotice {
    checked: boolean;
    headline: string;
    detail: string;
    limitation: string | null;
}
