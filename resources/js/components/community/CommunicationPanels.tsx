import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';

export type AnnouncementRow = {
    id: string;
    body: string;
    scope: string;
    author: string;
    published: string;
};

export type ForumRow = {
    id: string;
    title: string;
    course: string;
    posts: number;
    last_post: string;
};

export type GroupRow = {
    id: string;
    name: string;
    course: string;
    members: number;
};

export type DeliverySummary = {
    pending: number;
    delivered: number;
    failed: number;
    failures: {
        id: string;
        body: string;
        channel: string;
        attempts: number;
        error: string;
    }[];
};

export function AnnouncementsPanel({ announcements, body, error, processing, change, publish }: {
    announcements: AnnouncementRow[];
    body: string;
    error?: string;
    processing: boolean;
    change: (body: string) => void;
    publish: (event: React.FormEvent<HTMLFormElement>) => void;
}) {
    return (
        <div className="space-y-4">
            <Card title="Publish an institution announcement">
                <form className="space-y-3" onSubmit={publish}>
                    <label className="block">
                        <span className="label">Message</span>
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
                        <button
                            type="submit"
                            className="btn btn-primary"
                            disabled={processing}
                        >
                            Publish
                        </button>
                    </div>
                </form>
            </Card>
            <Card title="Published announcements" bodyClassName="divide-y divide-ink-100">
                {announcements.length === 0 && <p className="text-sm text-ink-500">No announcements yet.</p>}
                {announcements.map((row) => (
                    <article key={row.id} className="py-3">
                        <p className="text-[13px] text-ink-800">{row.body}</p>
                        <p className="mt-1 text-xs text-ink-500">
                            {row.scope} · {row.author} · {row.published}
                        </p>
                    </article>
                ))}
            </Card>
        </div>
    );
}

export function ForumsPanel({ forums }: { forums: ForumRow[] }) {
    return (
        <Card title="Course forums" bodyClassName="divide-y divide-ink-100">
            {forums.length === 0 && <p className="text-sm text-ink-500">No forums have been opened.</p>}
            {forums.map((row) => (
                <div key={row.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div>
                        <p className="text-[13px] font-medium text-ink-800">{row.title}</p>
                        <p className="text-xs text-ink-500">{row.course}</p>
                    </div>
                    <p className="text-xs text-ink-500">{row.posts} posts · last {row.last_post}</p>
                </div>
            ))}
        </Card>
    );
}

export function GroupsPanel({ groups }: { groups: GroupRow[] }) {
    return (
        <Card title="Study groups" bodyClassName="divide-y divide-ink-100">
            {groups.length === 0 && <p className="text-sm text-ink-500">No study groups exist.</p>}
            {groups.map((row) => (
                <div key={row.id} className="flex items-center justify-between gap-2 py-3">
                    <p className="text-[13px] text-ink-800">{row.name}</p>
                    <p className="text-xs text-ink-500">{row.course} · {row.members} members</p>
                </div>
            ))}
        </Card>
    );
}

export function DeliveryPanel({ deliveries }: { deliveries: DeliverySummary }) {
    return (
        <div className="space-y-4">
            <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                <Card title="Pending">
                    <p className="text-2xl font-semibold tnum">{deliveries.pending}</p>
                </Card>
                <Card title="Delivered">
                    <p className="text-2xl font-semibold tnum">{deliveries.delivered}</p>
                </Card>
                <Card title="Failed">
                    <p className="text-2xl font-semibold tnum">{deliveries.failed}</p>
                </Card>
            </div>
            <Card title="Failed deliveries" bodyClassName="divide-y divide-ink-100">
                {deliveries.failures.length === 0 && <p className="text-sm text-ink-500">No failed deliveries.</p>}
                {deliveries.failures.map((row) => (
                    <div key={row.id} className="py-3">
                        <p className="text-[13px] text-ink-800">{row.body}</p>
                        <p className="mt-1 text-xs text-ink-500">
                            {row.channel} · {row.attempts} attempts · {row.error}
                        </p>
                    </div>
                ))}
            </Card>
            <Note tone="amber">
                Retrying a failed delivery is available from the delivery recovery queue.
            </Note>
        </div>
    );
}