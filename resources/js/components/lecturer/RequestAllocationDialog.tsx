import { useId } from 'react';
import { Form } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';

type Props = {
    requestUrl: string;
    offeringsUrl: string;
    close: () => void;
    sent: () => void;
};

/** Files a teaching-allocation request for a course the lecturer does not teach yet. */
export function RequestAllocationDialog({ requestUrl, offeringsUrl, close, sent }: Props) {
    const noteId = useId();

    return (
        <Sheet
            open
            onOpenChange={(open) => {
                if (!open) {
                    close();
                }
            }}
        >
            <SheetContent className="learning-session-sheet" showCloseButton={false}>
                <Form
                    id="allocation-request"
                    action={requestUrl}
                    method="post"
                    onSuccess={sent}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                                <div>
                                    <SheetTitle className="text-[15px] text-ink-900">
                                        Request allocation
                                    </SheetTitle>
                                    <SheetDescription className="mt-0.5 text-[13px] text-ink-500">
                                        Ask the academic office to assign you to another course.
                                    </SheetDescription>
                                </div>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={close}
                                    disabled={processing}
                                    aria-label="Close panel"
                                >
                                    Close
                                </button>
                            </div>
                            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-5" data-scroll>
                                <SearchableSelect
                                    name="offering_id"
                                    label="Course"
                                    href={offeringsUrl}
                                    hint="Search by course code or title. Only courses you do not already teach are offered."
                                    required
                                    error={errors.offering_id}
                                />
                                <div className="grid gap-1.5">
                                    <label
                                        className="text-sm font-medium text-ink-700"
                                        htmlFor={noteId}
                                    >
                                        Why this allocation? (optional)
                                    </label>
                                    <textarea
                                        id={noteId}
                                        name="note"
                                        className="input min-h-24"
                                        maxLength={500}
                                        disabled={processing}
                                    />
                                    {errors.note && (
                                        <p className="text-sm text-rose-700" role="alert">{errors.note}</p>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap justify-end gap-2 border-t border-ink-100 p-4">
                                <button
                                    type="button"
                                    className="btn btn-outline"
                                    onClick={close}
                                    disabled={processing}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn btn-primary"
                                    disabled={processing}
                                >
                                    {processing ? 'Sending…' : 'Send request'}
                                </button>
                            </div>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
