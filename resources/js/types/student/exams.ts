/**
 * The learner's exam hall: the papers they may sit, the window each one is open in, the conditions its hall
 * runs under, and the one control the server would accept for that row right now.
 *
 * Nothing here decides eligibility. Every field is the same number `StartAttempt` enforces — the
 * accommodation-adjusted window, the attempt cap and the newest attempt — so the list can only offer an
 * action the POST behind it would honour. No mark, question count, answer key, breach tally or grade
 * record exists in these props, and none may be added: what a paper is watchable is stated, what it is
 * worth never is.
 */

import type { SebHall } from '@/types/assessments/seb';

/** The closed set of row states, in the order the hall lists them: what to act on, then history. */
export type StudentExamState = 'in_progress' | 'open' | 'upcoming' | 'submitted' | 'closed';

/** The badge tones the portal already defines; the server picks the tone, the page never maps one. */
export type StudentExamTone = 'amber' | 'emerald' | 'rose' | 'sky' | 'slate';

/**
 * The conditions one sitting holds its candidates to, normalised server-side by the same reader that
 * enforces them, so the rules stated here are the rules the paper applies. `limit` is the breach count the
 * hall charges up to and `auto_end` is what reaching it costs; neither is a tally of anything yet.
 *
 * `seb` is the same reading of the Safe Exam Browser condition, with the addresses the candidate needs to get
 * the paper into SEB. Absent on a hall built before the switch landed, where it means the sitting asks for no
 * client at all.
 */
export type StudentExamHall = {
    fullscreen: boolean;
    tabs: boolean;
    hidden: boolean;
    copy: boolean;
    print: boolean;
    devtools: boolean;
    camera: boolean;
    limit: number;
    auto_end: boolean;
    seb?: SebHall;
};

/**
 * The conditions one sitting runs under, in the shape `Examination::lockdown()` normalises and
 * `ExamSessionController` hands to the paper: every control off and a zero threshold until a lecturer sets
 * them, so a policy written before the hall grew its switches still means what it meant when it was saved.
 *
 * `max_violations` is the count the hall charges up to and `auto_submit_on_breach` what reaching it costs.
 * The paper reads its rules from here and never from anything it kept for itself, because a page a candidate
 * can open in a tools panel is a page they can edit.
 */
export type IntegrityPolicy = {
    observe_visibility: boolean;
    require_fullscreen: boolean;
    block_tab_switching: boolean;
    prevent_copy: boolean;
    prevent_print: boolean;
    block_devtools: boolean;
    max_violations: number;
    auto_submit_on_breach: boolean;
};

/** The observations a candidate's own page may report, the same closed set `IntegrityEvent::reportable()`. */
export const integritySignals = [
    'exam.page_hidden',
    'exam.fullscreen_exit',
    'exam.window_blur',
    'exam.copy_attempt',
    'exam.print_attempt',
    'exam.devtools_open',
] as const;

/** One reported observation; every other integrity event is written by the platform, never by the page. */
export type IntegritySignal = (typeof integritySignals)[number];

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
    /** The endpoint that records this reading of the conditions, offered for exactly as long as `start_url` is. */
    acknowledge_url: string | null;
    /** The conditions this sitting runs under, always stated so a paper is never entered blind. */
    hall: StudentExamHall;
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
