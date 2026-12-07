import type { Question } from './Answer';
import type { AttemptState } from '@/components/assessments/contracts';

/**
 * The attempt the paper is rendered with.
 *
 * `id`, `state` and `expires_at` are the keys the paper has always been given; the rest is the sitting
 * this attempt was opened under, as read by the server rather than guessed by the page.
 */
export type PaperAttempt = {
    id: string;
    state: AttemptState;
    expires_at: string;
    ordinal: number;
    max_attempts: number;
    total_marks: string;
    opens_at: string;
    closes_at: string;
};

/** A question this paper carries, beside the mark its author set for it. */
export type PaperQuestion = Question & { marks: string };

/** What the autosave hook last reported for one question: unsaved work and an accepted answer. */
export type QuestionProgress = {
    dirty: boolean;
    answered: boolean;
};
