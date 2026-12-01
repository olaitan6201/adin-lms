import type { ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { CreationHint } from '@/components/community/CommunicationHint';
import { Table } from '@/components/ui/data-display/Table';
import type { ForumRow, ThreadRead, ThreadRow } from './CommunicationTypes';

export function ForumsPanel({ forums, columns }: { forums: ForumRow[]; columns: string[] }) {
    return (
        <Card
            title="Forums"
            subtitle="Course forums with moderated threads, peer and group discussion"
            actions={(
                <CreationHint>
                    New forums are opened on a course board, because a forum belongs to one offering.
                </CreationHint>
            )}
        >
            <Table
                caption="Course forums"
                scrollLabel="Course forums table"
                columns={columns}
                rowKeys={forums.map((forum) => forum.id)}
                empty="No forums have been opened yet."
                rows={forums.map(forumCells)}
            />
        </Card>
    );
}

export function ThreadsPanel({ threads, columns }: { threads: ThreadRead; columns: string[] }) {
    return (
        <Card
            title="Recent threads"
            subtitle="The most recent visible threads, newest first, up to fifteen"
            actions={(
                <Badge tone={threads.hidden > 0 ? 'amber' : 'emerald'}>
                    {threads.hidden > 0 ? `${threads.hidden} posts hidden` : 'No posts hidden'}
                </Badge>
            )}
        >
            <Table
                caption="Recent discussion threads"
                scrollLabel="Recent threads table"
                columns={columns}
                rowKeys={threads.list.map((thread) => thread.id)}
                empty="No threads have been opened yet."
                rows={threads.list.map(threadCells)}
            />
        </Card>
    );
}

/** The Moderate cell is the real moderation surface, and only when policy allows it. */
function forumCells(forum: ForumRow): ReactNode[] {
    return [
        (
            <div key="forum" className="min-w-0">
                <p className="truncate text-[13px] font-medium text-ink-800">{forum.title}</p>
                <p className="truncate text-[11.5px] text-ink-400">{forum.course}</p>
            </div>
        ),
        <span key="threads" className="text-[13px] tnum">{forum.threads}</span>,
        <span key="posts" className="text-[13px] tnum">{forum.posts}</span>,
        <span key="last" className="text-[12.5px] text-ink-500">{forum.last_post}</span>,
        forum.moderate === null
            ? <span key="moderation" className="text-[11.5px] text-ink-400">Not yours to moderate</span>
            : (
                <Action
                    key="moderation"
                    size="sm"
                    href={forum.moderate}
                    aria-label={`Moderate ${forum.title}`}
                >
                    Moderate
                </Action>
            ),
    ];
}

function threadCells(thread: ThreadRow): ReactNode[] {
    return [
        (
            <div key="thread" className="min-w-0">
                <p className="truncate text-[13px] font-medium text-ink-800">{thread.title}</p>
                <p className="truncate text-[11.5px] text-ink-400">{thread.forum}</p>
            </div>
        ),
        <span key="author" className="text-[13px] text-ink-600">{thread.author}</span>,
        <span key="replies" className="text-[13px] tnum">{thread.replies}</span>,
        <span key="updated" className="text-[12.5px] text-ink-500">{thread.updated}</span>,
        thread.open === null
            ? <span key="open" className="text-[11.5px] text-ink-400">Forum removed</span>
            : (
                <Action
                    key="open"
                    size="sm"
                    href={thread.open}
                    aria-label={`Open ${thread.title}`}
                >
                    Open
                </Action>
            ),
    ];
}
