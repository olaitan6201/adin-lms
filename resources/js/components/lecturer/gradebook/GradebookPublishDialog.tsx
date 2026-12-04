import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Props = {
    learners: number;
    errors: string;
    processing: boolean;
    dismiss: (open: boolean) => void;
    cancel: () => void;
    publish: () => void;
};

/** The prototype's publish confirmation, kept open while the release request runs. */
export function GradebookPublishDialog({ learners, errors, processing, dismiss, cancel, publish }: Props) {
    return (
        <Dialog open onOpenChange={dismiss}>
            <DialogContent showCloseButton={false}>
                <DialogHeader>
                    <DialogTitle>Publish results</DialogTitle>
                    <DialogDescription>
                        Publishing releases these approved results to {learners} students. A mark recorded
                        later forms a new result revision that needs its own approval.
                    </DialogDescription>
                </DialogHeader>
                <p role="status" className="text-sm text-rose-700 empty:hidden">
                    {errors}
                </p>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={cancel}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="default"
                        disabled={processing}
                        onClick={publish}
                    >
                        {processing ? 'Publishing…' : 'Publish results'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
