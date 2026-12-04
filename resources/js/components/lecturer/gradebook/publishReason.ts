import type { GradebookRelease } from '@/types/assessments/gradebookDesk';

/**
 * Why the lecturer desk cannot publish, read from the release state the server sent. The publish
 * endpoint and the offering come from the page, so a missing one is a reason too.
 */
export function publishBlockReason(
    release: GradebookRelease | null,
    publish: string | null,
    offering: string | null,
): string | null {
    if (offering === null) {
        return 'Choose a course offering first.';
    }

    if (publish === null) {
        return 'Only an examination officer can publish results.';
    }

    if (release === null) {
        return 'This course has no gradebook yet.';
    }

    if (release.state === 'no_learners') {
        return 'There is no registered learner on this gradebook yet.';
    }

    if (release.state === 'awaiting_approval') {
        return `${release.awaiting} of ${release.learners} results still need moderation approval.`;
    }

    return release.state === 'released' ? 'Every approved result is already released.' : null;
}
