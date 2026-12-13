/**
 * The learner's exam hall: the papers they may sit, the window each one is open in, and the one control
 * the server would accept for that row right now.
 *
 * Nothing here decides eligibility. Every field is the same number `StartAttempt` enforces — the
 * accommodation-adjusted window, the attempt cap and the newest attempt — so the list can only offer an
 * action the POST behind it would honour. No mark, question count, answer key or visibility record exists
 * in these props, and none may be added.
 */

/** The closed set of row states, in the order the hall lists them: what to act on, then history. */
export type StudentExamState = 'in_progress' | 'open' | 'upcoming' | 'submitted' | 'closed';

/** The badge tones the portal already defines; the server picks the tone, the page never maps one. */
export type StudentExamTone = 'amber' | 'emerald' | 'rose' | 'sky' | 'slate';

export type StudentExamRow = {
    id: string;
    title: string;
    /** The offering's course code, from the register scope the dashboard already builds. */
    course_code: string;
    /** The learner's own window as an ISO instant: `LearnerTime` renders it in the reader's clock. */
    opens_at: string;
    closes_at: string;
    /** The cap and the newest ordinal, both read the way `StartAttempt` enforces them, in the server's words. */
    attempts: string;
    state: StudentExamState;
    /** The server's own state words, so this row and the paper agree on what stage the sitting is at. */
    state_label: string;
    tone: StudentExamTone;
    /** The start endpoint, present only while the window is open and an attempt remains. */
    start_url: string | null;
    /**
     * The paper itself, for resuming a live attempt or reading back a submitted one. The address carries
     * the sitting's own id, so the row needs no separate attempt field to name the paper it opens.
     */
    href: string | null;
};

export type StudentExamsProps = {
    exams: {
        description: string;
        rows: StudentExamRow[];
    };
};
