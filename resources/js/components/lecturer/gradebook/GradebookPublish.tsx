import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { GradebookPublishDialog } from '@/components/lecturer/gradebook/GradebookPublishDialog';
import { publishBlockReason } from '@/components/lecturer/gradebook/publishReason';
import { Action } from '@/components/ui/controls/Action';
import type { GradebookRelease } from '@/types/assessments/gradebookDesk';

type Props = {
    offering: string | null;
    publish: string | null;
    release: GradebookRelease | null;
    /** The card repeats the header action, where the reason stays a title instead of a caption. */
    compact?: boolean;
};

/**
 * The prototype's Publish results control: the confirmation modal and the server-decided reason
 * the action stays disabled. Publication itself is the examination officer's authority.
 */
export function GradebookPublish({ offering, publish, release, compact = false }: Props) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({});
    const reason = publishBlockReason(release, publish, offering);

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

    function cancel() {
        setConfirming(false);
    }

    if (reason !== null) {
        if (compact) {
            return (
                <Action
                    icon="check"
                    variant="primary"
                    size="sm"
                    title={reason}
                    disabled
                >
                    Publish results
                </Action>
            );
        }

        return (
            <span className="inline-flex flex-col items-start gap-1">
                <Action
                    icon="check"
                    variant="primary"
                    title={reason}
                    disabled
                    aria-describedby="gradebook-publish-block"
                >
                    Publish results
                </Action>
                <small id="gradebook-publish-block" className="text-xs text-ink-400">
                    {reason}
                </small>
            </span>
        );
    }

    return (
        <>
            <Action
                icon="check"
                variant="primary"
                size={compact ? 'sm' : undefined}
                onClick={() => {
                    setConfirming(true);
                }}
            >
                Publish results
            </Action>
            {confirming && (
                <GradebookPublishDialog
                    learners={release?.learners ?? 0}
                    errors={Object.values(form.errors).join(' ')}
                    processing={form.processing}
                    dismiss={dismiss}
                    cancel={cancel}
                    publish={publishResults}
                />
            )}
        </>
    );
}
