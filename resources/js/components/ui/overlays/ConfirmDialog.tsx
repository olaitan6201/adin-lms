import { Button } from '@/components/ui/button';
import { MountedDialog } from './MountedDialog';
import { useId } from 'react';

/**
 * Confirmation for a destructive action. Confirm fires the caller's handler;
 * Cancel is the safe default focus and closing the dialog never submits.
 */
export function ConfirmDialog({ title, message, confirmLabel, onConfirm, close }: {
    title: string;
    message: string;
    confirmLabel: string;
    onConfirm: () => void;
    close: () => void;
}) {
    const heading = useId();

    return (
        <MountedDialog
            labelledBy={heading}
            close={close}
            wrapTabFocus
            className="m-auto w-full max-w-sm bg-white p-5 text-sm shadow-xl backdrop:bg-ink-900/45"
        >
            <h2 id={heading} className="text-[15px] font-semibold text-ink-900">
                {title}
            </h2>
            <p className="mt-2 text-[13px] leading-5 text-ink-600">
                {message}
            </p>
            <div className="mt-4 flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={close}
                    autoFocus
                >
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    onClick={onConfirm}
                >
                    {confirmLabel}
                </Button>
            </div>
        </MountedDialog>
    );
}
