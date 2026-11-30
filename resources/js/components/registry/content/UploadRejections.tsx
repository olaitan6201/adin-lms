import { Table } from '@/components/ui/data-display/Table';
import type { UploadRejection } from './uploadAllowList';

/** The ledger writes an ISO-8601 stamp; the desk shows the minute it recorded, without inventing a zone. */
function stamped(at: string | null): string {
    if (at === null) {
        return '—';
    }

    return `${at.slice(0, 10)} ${at.slice(11, 16)}`;
}

function named(rejection: UploadRejection): string {
    return rejection.by ?? 'Removed account';
}

/**
 * Upload rejections the server recorded in audit_logs before any file was written,
 * so the panel can show the operator what the allow-list actually refused.
 */
export function UploadRejections({ rejections }: { rejections: UploadRejection[] }) {
    return (
        <div className="mt-4 border-t border-ink-100 pt-4">
            <h3 className="text-[13px] font-semibold text-ink-800">Recent upload rejections</h3>
            <p className="mt-0.5 text-[12px] text-ink-500">
                Written by the server when a revision write was refused, before the file reached private storage.
            </p>
            <div className="mt-3">
                <Table
                    columns={['File', 'Type', 'Reason', 'Refused by', 'When']}
                    rowKeys={rejections.map((rejection) => `${rejection.file}-${rejection.at}`)}
                    empty="No upload has been refused by the allow-list."
                    scrollLabel="Recent upload rejections"
                    rows={rejections.map((rejection) => [
                        <span
                            key="file"
                            className="block max-w-[220px] truncate text-[13px] font-medium text-ink-800"
                            title={rejection.file}
                        >
                            {rejection.file}
                        </span>,
                        <span key="extension" className="font-mono text-[11.5px] text-ink-600">
                            {rejection.extension === '' ? 'none' : rejection.extension.toUpperCase()}
                        </span>,
                        <span key="reason" className="font-mono text-[11.5px] text-rose-700">
                            {rejection.reason}
                        </span>,
                        <span key="by" className="text-[13px] text-ink-600">
                            {named(rejection)}
                        </span>,
                        <span key="at" className="text-[13px] text-ink-500 tnum">
                            {stamped(rejection.at)}
                        </span>,
                    ])}
                />
            </div>
        </div>
    );
}
