import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Action } from '@/components/ui/controls/Action';
import { Button } from '@/components/ui/button';
import type { GradebookRelease } from '@/types/assessments/gradebookDesk';

type Props = {
    offering: string;
    publish: string | null;
    release: GradebookRelease | null;
};

/**
 * Gradebook release control for the desk header: the prototype's Publish results confirmation
 * modal, the reason the sheet is not eligible while the action stays disabled, and the record of
 * the published batch once the desk reloads. Eligibility is decided by the server.
 */
export function GradebookPublish({ offering, publish, release }: Props) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ offering });
    const published = release?.published ?? null;
    const reason = blockReason(release, publish);

    function publishResults() {
        if (publish === null) {
            return;
        }

        form.post(publish, {
            preserveScroll: true,
            onSuccess: () => {
                setConfirming(false);
            },
        });
    }

    function dismiss(next: boolean) {
        if (!next && !form.processing) {
            setConfirming(false);
        }
    }

    return (
        <>
            {published !== null && (
                <span className="text-xs text-ink-500" data-testid="gradebook-published">
                    Published v{published.version} by {published.by} · {published.at}
                </span>
            )}
            {reason === null ? (
                <Action
                    icon="check"
                    variant="primary"
                    onClick={() => {
                        setConfirming(true);
                    }}
                >
                    Publish results
                </Action>
            ) : (
                <>
                    <Action
                        icon="check"
                        variant="primary"
                        disabled
                        aria-describedby="gradebook-publish-block"
                    >
                        Publish results
                    </Action>
                    <small id="gradebook-publish-block" className="text-xs text-ink-400">
                        {reason}
                    </small>
                </>
            )}
            {confirming && (
                <Dialog open onOpenChange={dismiss}>
                    <DialogContent showCloseButton={false}>
                        <DialogHeader>
                            <DialogTitle>Publish results</DialogTitle>
                            <DialogDescription>
                                Publishing releases these approved results to {release?.learners ?? 0} students.
                                A mark recorded later forms a new result revision that needs its own approval.
                            </DialogDescription>
                        </DialogHeader>
                        <p role="status" className="text-sm text-rose-700 empty:hidden">
                            {Object.values(form.errors).join(' ')}
                        </p>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => {
                                    setConfirming(false);
                                }}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="button"
                                variant="default"
                                disabled={form.processing}
                                onClick={publishResults}
                            >
                                {form.processing ? 'Publishing…' : 'Publish results'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

/** Why the desk keeps Publish results disabled, read from the release state the server sent. */
function blockReason(release: GradebookRelease | null, publish: string | null): string | null {
    if (release === null) {
        return 'Choose a course offering first.';
    }

    if (publish === null) {
        return 'Publication is not available on this deployment.';
    }

    if (release.state === 'no_learners') {
        return 'There is no registered learner on this gradebook yet.';
    }

    if (release.state === 'awaiting_approval') {
        return `${release.awaiting} of ${release.learners} results still need moderation approval.`;
    }

    return release.state === 'released' ? 'Every approved result is already released.' : null;
}
