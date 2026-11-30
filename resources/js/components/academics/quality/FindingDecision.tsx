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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { DeskFinding } from './deskTypes';

/**
 * The decision a reviewer takes on one finding. The desk publishes the transition the policy
 * allows and the endpoint that records it; this control only collects the reason, because the
 * server chooses the next state and revalidates both the reason and the reviewer.
 */
export function FindingDecision({ finding }: { finding: DeskFinding }) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ reason: '' });

    if (finding.href === null || finding.decision === null) {
        return <span className="text-[12.5px] text-ink-400">No decision pending</span>;
    }

    function record() {
        if (finding.href === null) {
            return;
        }

        form.post(finding.href, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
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
            <Action
                size="sm"
                onClick={() => {
                    setConfirming(true);
                }}
            >
                {finding.decision}
            </Action>
            {confirming && (
                <Dialog open onOpenChange={dismiss}>
                    <DialogContent showCloseButton={false}>
                        <DialogHeader>
                            <DialogTitle>{finding.decision}</DialogTitle>
                            <DialogDescription>
                                {`${finding.title} moves from ${finding.label} and the audit trail keeps this reason`}
                            </DialogDescription>
                        </DialogHeader>
                        <Label className="grid gap-2">
                            Reason for the decision
                            <Textarea
                                name="reason"
                                rows={3}
                                required
                                maxLength={500}
                                autoComplete="off"
                                value={form.data.reason}
                                aria-invalid={form.errors.reason ? true : undefined}
                                onChange={(event) => {
                                    form.setData('reason', event.target.value);
                                }}
                            />
                        </Label>
                        <p role="alert" className="text-xs text-rose-700 empty:hidden">
                            {form.errors.reason}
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
                                disabled={form.processing}
                                onClick={record}
                            >
                                {form.processing ? 'Recording…' : finding.decision}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
