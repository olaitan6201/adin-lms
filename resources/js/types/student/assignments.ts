// The booking states are the enum's wire values, typed once in `types/assessments/peerReviewDesk`.
import type { PeerReviewState } from '@/types/assessments/peerReviewDesk';

/**
 * The learner's assignment register: every assignment in their registered courses, stated in the
 * learner's own submission terms. The page never formats or derives — the server owns every string,
 * the same rule `StudentOverviewPending` follows.
 */

/** The badge tones the portal already defines; wider than the dashboard tile's two words. */
export type StudentAssignmentTone = 'amber' | 'emerald' | 'rose' | 'sky' | 'slate';

export type StudentAssignmentRow = {
    id: string;
    title: string;
    /** The offering's course code, from the register scope the dashboard already builds. */
    code: string;
    /** `assignments.due_at` in the house `j M, H:i` form, app timezone, no suffix. */
    due: string;
    /** The learner-scoped state word; `Graded` is never emitted. */
    state: string;
    tone: StudentAssignmentTone;
    /** A released score only — `null` means nothing was released, and the cell shows absence. */
    score: string | null;
    /** `null` before `opens_at`: the flow 404s, so the control is absent rather than disabled. */
    href: string | null;
    /** The prototype's own row button words, chosen from this learner's state: `null` leaves the cell empty. */
    actionLabel: string | null;
};

/** Marked work returned to this learner. The register table is the only door, so this row carries none. */
export type StudentFeedbackRow = {
    id: string;
    title: string;
    code: string;
    feedback: string;
    score: string;
};

/** The soonest open assignment's own rules; the card is absent when no assignment is open. */
export type StudentAssignmentRules = {
    /** Names the assignment these rules belong to, course code included: the register below holds many. */
    subtitle: string;
    formats: string;
    maxSize: string;
    late: string;
    revision: string;
    individualOrGroup: string;
};

/** The learner's own latest hand-in, stated with the same state word the register row above it carries. */
export type StudentSubmissionRow = {
    /** The submission version id, so the key is this upload and not the assignment behind it. */
    id: string;
    title: string;
    /** `null` when the version carries no file: the work was typed, so nothing is named. */
    filename: string | null;
    /** `null` with no file to weigh — never `0 B` for a hand-in that uploaded nothing. */
    size: string | null;
    submitted: string;
    /** The stored receipt, which is nullable: `null` renders no receipt line. */
    receipt: string | null;
    state: string;
    tone: StudentAssignmentTone;
};

/**
 * Peer review, sent beside the register because it answers a different promise: the register speaks for this
 * learner's own work, this for somebody else's. `PeerReviewReader::for()` is the only source of these rows.
 */

/** One review this learner was paired to write. `stateLabel` is the enum's word, never a client-side switch. */
export type StudentPeerReviewRow = {
    id: string;
    title: string;
    code: string;
    state: PeerReviewState;
    stateLabel: string;
    /** A pseudonym-shaped label on a blind plan; the author's own label otherwise. */
    work: string;
    /** `null` once the booking is written, declined or out of time: the desk is absent, never disabled. */
    href: string | null;
};

/**
 * A review written about this learner's hand-in, released only after the window closed. The peer's figure is
 * absent by design — the mark a learner reads is still the one a lecturer released.
 */
export type StudentPeerReviewReceived = {
    id: string;
    /** The pseudonym standing in for the reviewer, e.g. `Reviewer 2`. */
    alias: string;
    title: string;
    comment: string | null;
};

export type StudentPeerReviews = {
    assigned: StudentPeerReviewRow[];
    received: StudentPeerReviewReceived[];
};

export type StudentAssignmentsData = {
    description: string;
    rows: StudentAssignmentRow[];
    /** Counted over every row, never over a visible slice. */
    outstanding: number;
    outstandingLabel: string;
    rules: StudentAssignmentRules | null;
    submissions: StudentSubmissionRow[];
    feedback: StudentFeedbackRow[];
    note: string;
    calendarHref: string | null;
};
