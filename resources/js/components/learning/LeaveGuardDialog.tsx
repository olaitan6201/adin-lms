import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

export function LeaveGuardDialog({ open, sessionTitle, url, cancel, proceed }: {
    open: boolean;
    sessionTitle: string;
    url: string | null;
    cancel: () => void;
    proceed: () => void;
}) {
    function openInNewTab() {
        if (url === null) {
            return;
        }

        window.open(url, '_blank', 'noopener,noreferrer');
        cancel();
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    cancel();
                }
            }}
        >
            <DialogContent className="ws-confirm" showCloseButton={false}>
                <DialogTitle className="text-[15px]">Leave the live classroom?</DialogTitle>
                <DialogDescription className="mt-1.5 text-[13px] leading-relaxed text-ink-500">
                    {`“${sessionTitle}” is running in this classroom. Leaving closes your view of the room; the class itself keeps running.`}
                </DialogDescription>
                <div className="mt-5 flex flex-wrap justify-end gap-2">
                    <button
                        type="button"
                        className="btn btn-outline"
                        autoFocus
                        onClick={cancel}
                    >
                        Cancel
                    </button>
                    <button type="button" className="btn btn-outline" onClick={openInNewTab}>
                        Open in new tab
                    </button>
                    <button type="button" className="btn btn-danger" onClick={proceed}>
                        Go anyway
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    );
}
