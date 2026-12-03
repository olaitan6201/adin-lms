import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { UploadRejections } from './UploadRejections';
import type { UploadAllowListState } from './uploadAllowList';

/** What the institution allow-list actually refused in the content library, kept where the uploads happen. */
export function UploadRejectionsPanel({ state }: { state: UploadAllowListState }) {
    return (
        <Card
            title="Recent upload rejections"
            subtitle="Files the server refused before they reached private storage"
        >
            {state.payload === null ? (
                state.failed ? (
                    <Note tone="amber">The upload ledger could not be read, so refused uploads are not shown.</Note>
                ) : (
                    <p role="status" className="text-[13px] text-ink-500">
                        Reading the upload ledger…
                    </p>
                )
            ) : (
                <UploadRejections rejections={state.payload.rejections} />
            )}
        </Card>
    );
}
