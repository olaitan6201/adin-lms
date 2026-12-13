import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { Table } from '@/components/ui/data-display/Table';
import type { AnnouncementRow } from './CommunicationTypes';

export function AnnouncementsPanel({ announcements, columns, recoveryUrl, title, titleError, body, error, processing, change, changeTitle, publish }: {
    announcements: AnnouncementRow[];
    columns: string[];
    recoveryUrl: string | null;
    title: string;
    titleError?: string;
    body: string;
    error?: string;
    processing: boolean;
    change: (body: string) => void;
    changeTitle: (title: string) => void;
    publish: (event: React.FormEvent<HTMLFormElement>) => void;
}) {
    return (
        <div className="space-y-4">
            <Card title="Publish an institution announcement">
                <form className="space-y-3" onSubmit={publish}>
                    <label className="block">
                        <span className="label">Title</span>
                        <input
                            className="input"
                            maxLength={191}
                            value={title}
                            onChange={(event) => changeTitle(event.target.value)}
                        />
                    </label>
                    {titleError && <p className="text-sm text-rose-600">{titleError}</p>}
                    <label className="block">
                        <span className="label">
                            Message
                            <span aria-hidden="true" className="required-mark">*</span>
                        </span>
                        <textarea
                            required
                            rows={3}
                            className="input"
                            value={body}
                            onChange={(event) => change(event.target.value)}
                        />
                    </label>
                    {error && <p className="text-sm text-rose-600">{error}</p>}
                    <div className="flex justify-end">
                        <button type="submit" className="btn btn-primary" disabled={processing}>
                            Publish
                        </button>
                    </div>
                </form>
            </Card>
            <Card
                title="Announcements and notices"
                subtitle="Lecturer announcements and administrative notices, delivered to their audience by email"
                actions={<Badge tone="slate">{`${announcements.length} notices`}</Badge>}
            >
                <Table
                    caption="Announcements and notices"
                    scrollLabel="Announcements table"
                    columns={columns}
                    rowKeys={announcements.map((row) => row.id)}
                    empty="No announcements have been written yet."
                    rows={announcements.map(announcementCells)}
                />
            </Card>
            {recoveryUrl !== null && <DeliveryRecoveryLink recoveryUrl={recoveryUrl} />}
        </div>
    );
}

/**
 * The delivery recovery desk owns failed notice attempts, counts and retrying.
 * This desk only hands over to it, so no second copy of that read model is
 * shipped here, and the hand-off appears only for an operator who can use it.
 */
function DeliveryRecoveryLink({ recoveryUrl }: { recoveryUrl: string }) {
    return (
        <Note tone="sky">
            <span className="block space-y-1">
                <span className="block text-[13px] font-medium text-ink-800">
                    Notice deliveries that fail are reviewed on the delivery recovery queue.
                </span>
                <span className="block text-[12.5px] text-ink-600">
                    Read the failure, then retry the attempt there. Nothing on this tab repeats that queue.
                </span>
                <span className="mt-2 block">
                    <Action size="sm" href={recoveryUrl}>
                        Delivery recovery queue
                    </Action>
                </span>
            </span>
        </Note>
    );
}

/** Channel selection is not modelled per notice, so the prototype Channels column is absent. */
function announcementCells(row: AnnouncementRow): ReactNode[] {
    return [
        (
            <div key="notice" className="min-w-0">
                <p className="line-clamp-2 text-[13px] font-medium text-ink-800">{row.body}</p>
                <p className="truncate text-[11.5px] text-ink-400">{row.author}</p>
            </div>
        ),
        <Badge key="scope" tone="slate">{row.scope}</Badge>,
        <span key="published" className="text-[13px] text-ink-500">{row.published}</span>,
        <Badge key="status" tone={row.status === 'Sent' ? 'emerald' : 'amber'}>{row.status}</Badge>,
    ];
}
