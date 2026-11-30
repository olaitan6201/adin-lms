import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import type { UploadAllowListState } from './uploadAllowList';

/** Panel title and subtitle taken from the prototype's uploadAllowList() card head. */
export const ALLOW_LIST_HEAD = {
    title: 'Upload allow-list',
    subtitle: 'What a lecturer may attach, and the validation applied to each type',
};

/** The two states a desk must never leave blank: the read is in flight, or the read was refused. */
export function AllowListFallback({ state }: { state: UploadAllowListState }) {
    if (!state.failed) {
        return (
            <Card {...ALLOW_LIST_HEAD}>
                <div aria-busy="true" className="space-y-2">
                    <p role="status" className="text-[13px] text-ink-500">
                        Reading the institution upload allow-list…
                    </p>
                    {[0, 1, 2].map((step) => (
                        <div className="h-9 w-full animate-pulse rounded-lg bg-ink-50" key={step} />
                    ))}
                </div>
            </Card>
        );
    }

    return (
        <Card {...ALLOW_LIST_HEAD}>
            <Note tone="amber">
                The allow-list could not be read, so the admitted types are not shown and cannot be edited here. The
                server still refuses a file outside the allow-list before it stores it.
            </Note>
            <div className="mt-3 flex justify-end">
                <Action size="sm" variant="outline" onClick={state.reload}>
                    Try again
                </Action>
            </div>
        </Card>
    );
}
