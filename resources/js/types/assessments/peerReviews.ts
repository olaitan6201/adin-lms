/**
 * The staff peer review desk, typed as the backend sends it.
 *
 * `PeerReviewDesk::read` answers the `desk` prop and `PeerReviewSettings::wire` answers its `peer` half. Every
 * score in here is the server's own formatted string: a peer figure is advisory and never a mark, so nothing in
 * this contract may be summed, averaged or reformatted in the browser.
 */

/** Wire value of App\Enums\Assessment\PeerInfluence. */
export type PeerInfluence = 'advisory' | 'weighted';

/** The words App\Enums\Assessment\PeerInfluence::label prints for each influence. */
export const peerInfluenceLabels: Record<PeerInfluence, string> = {
    advisory: 'Advisory only',
    weighted: 'Offered to the marker',
};

/** App\Services\Assessment\PeerReviewSettings::MAX_REVIEWERS — the most reviewers one script can be booked to. */
export const maxPeerReviewers = 10;

/** One assignment's plan, as PeerReviewSettings::wire serialises it for the editor. */
export type PeerReviewPlan = {
    enabled: boolean;
    reviewers: number;
    blind: boolean;
    influence: PeerInfluence;
    influenceLabel: string;
    weight: number;
    /** App-timezone ISO-8601 stamps. Null means the plan falls back to the assignment's own window. */
    opens_at: string | null;
    closes_at: string | null;
    /** Whether a reviewer may act at the instant the desk was read. */
    open: boolean;
    closed: boolean;
};

/** Wire value of App\Enums\Assessment\PeerReviewState, as SubmissionReview::shownState reports it. */
export type PeerReviewState = 'assigned' | 'submitted' | 'declined' | 'expired';

/** The tone the desk gives each state, in the order a reader judges them. */
export const peerReviewStateTones: Record<PeerReviewState, string> = {
    assigned: 'sky',
    submitted: 'emerald',
    declined: 'rose',
    expired: 'slate',
};

/** The party behind one booking, which only a marker's desk carries. Absent when no booking was ever made. */
export type PeerReviewer = {
    matric: string;
    team: string | null;
};

/** One booked review: the pseudonym the author reads, how far it got, and the name only the marker is given. */
export type PeerReviewBooking = {
    id: string;
    /** The pseudonym, e.g. `Reviewer 2`, which is what a blind plan leaves the author. */
    alias: string;
    state: PeerReviewState;
    stateLabel: string;
    /** The peer score already formatted by DeskPoints::show. Never a mark. */
    points: string | null;
    written: string | null;
    comment: string | null;
    reviewer: PeerReviewer | null;
};

/** What the written reviews add up to for one script. An absent mean is null rather than zero. */
export type PeerReviewAggregate = {
    reviews: number;
    mean: string | null;
};

/** One script the desk lists, with every booking made against its newest revision. */
export type PeerReviewRow = {
    version: string;
    revision: number;
    submitted: string;
    late: boolean;
    authors: string[];
    team: string | null;
    files: string[];
    reviews: PeerReviewBooking[];
    aggregate: PeerReviewAggregate;
};

/** How far the plan has got. `booked` counts the scripts that have at least one reviewer. */
export type PeerReviewCounts = {
    scripts: number;
    booked: number;
    written: number;
    waiting: number;
    declined: number;
};

/** The `desk` prop, which is PeerReviewDesk::read. */
export type PeerReviewDeskData = {
    peer: PeerReviewPlan;
    counts: PeerReviewCounts;
    rows: PeerReviewRow[];
};

/** The `assignment` header PeerReviewDeskController::index sends. */
export type PeerReviewAssignment = {
    id: string;
    title: string;
    course: string;
    groupWork: boolean;
    dueAt: string;
    closesAt: string;
    /** Relative POST target for the plan, from the assignments.peer-reviews.configure route. */
    settings: string;
};

/** What the desk page renders: the assignment header and everything read from its review plan. */
export type PeerReviewProps = {
    assignment: PeerReviewAssignment;
    desk: PeerReviewDeskData;
    /** The pairing outcome `PeerReviewDeskController::assign` flashes as `status`, read back on the index render. */
    flash?: string | null;
};
