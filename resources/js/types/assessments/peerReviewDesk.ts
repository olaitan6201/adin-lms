/**
 * The learner's side of peer review, typed as `PeerReviewReader` writes it.
 *
 * Every readable word on the wire is the server's own: the state copy arrives as `stateLabel` from
 * `App\Enums\Assessment\PeerReviewState::label()`, the points strings are already trimmed by `DeskPoints::show`,
 * and the author is only ever `work`. Nothing here restates that copy and nothing here carries an author
 * identifier — the reader class is the anonymity boundary, so a blind plan simply sends no identifier to hide.
 */

/** The wire values of `App\Enums\Assessment\PeerReviewState`. Labels arrive separately as `stateLabel`. */
export type PeerReviewState = 'assigned' | 'submitted' | 'declined' | 'expired';

/** One level of the assignment item's own rubric. `points` is the stored decimal, already trimmed. */
export type PeerReviewLevel = {
    id: string;
    label: string;
    points: string;
    description: string | null;
};

/** One rubric criterion. The ids are what the write sends back, so a level is chosen by id and nothing else. */
export type PeerReviewCriterion = {
    id: string;
    title: string;
    description: string | null;
    levels: PeerReviewLevel[];
};

/**
 * `assessment_items.rubric`, as `AssessmentPolicy::rubric()` writes it. An item with no criteria — or no rubric at
 * all — is scored by a total, so the desk shows one shape or the other and never both.
 */
export type PeerReviewRubric = {
    guide?: string;
    criteria?: PeerReviewCriterion[];
};

/** An attachment on the work under review. `href` is the review's own file route; the desk names no file. */
export type PeerReviewFile = {
    id: string;
    href: string;
};

/** A level this reviewer chose, keyed by the rubric ids — the stored payload, in the field names the form sends. */
export type PeerReviewSelection = {
    criterion: string;
    level: string;
    feedback: string | null;
};

/** The review already written, echoed so the desk can be read instead of written a second time. */
export type PeerReviewWritten = {
    comment: string | null;
    /** Derived on the server from the chosen levels on a scored rubric, or the total typed on an item without one. */
    points: string | null;
    selections: PeerReviewSelection[];
    /** `submitted_at` as an ISO instant. */
    written: string;
};

/** `PeerReviewReader::desk()` — one booked review, and the two writes the booking entitles this learner to. */
export type PeerReview = {
    id: string;
    /** The pseudonym the author is shown in place of a person, e.g. `Reviewer 2`. */
    alias: string;
    title: string;
    /** Course code of the offering; an empty string when the offering carries no course row. */
    code: string;
    state: PeerReviewState;
    stateLabel: string;
    /** Whether the plan hides the author. Drives what the desk may say at all. */
    blind: boolean;
    /** The author's own label: the standing `Anonymous submission` while the plan is blind. */
    work: string;
    /** The typed hand-in. `null` when the work arrived as files only. */
    body: string | null;
    files: PeerReviewFile[];
    rubric: PeerReviewRubric | null;
    /** The item maximum, trimmed for reading. */
    maximum: string;
    review: PeerReviewWritten | null;
    /** The server's own answer to "may this booking still be written". False makes the desk read-only. */
    write: boolean;
    /** `peer-reviews.submit` for this booking. */
    submit: string;
    /** `peer-reviews.decline` for this booking. */
    decline: string;
};
