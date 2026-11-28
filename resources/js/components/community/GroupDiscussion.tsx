import { useRef, type FormEvent } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Avatar } from '@/components/registry/people/Person';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Icon } from '@/components/icons/Icon';
import type { Group, GroupPost } from '@/types/community/communication';

type Props = {
    group: Group;
    items: GroupPost[];
    postToGroup: (event: FormEvent<HTMLFormElement>) => void;
};
export function GroupDiscussion({ group, items, postToGroup }: Props) {
    const files = useRef<HTMLHeadingElement>(null);
    const composer = useRef<HTMLTextAreaElement>(null);

    return (
        <Card
            title={group.name}
            subtitle={`${group.course} · ${group.members.length} members · private to the group and the teaching staff`}
            bodyClassName="p-0"
            actions={
                <>
                    <Action size="sm" icon="paperclip" onClick={() => files.current?.focus()}>
                        Shared files
                    </Action>
                    <Action
                        size="sm"
                        variant="primary"
                        icon="send"
                        aria-label="Post a group message"
                        onClick={() => composer.current?.focus()}
                    >
                        Post
                    </Action>
                </>
            }
        >
            <div className="grid divide-y divide-ink-100 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:divide-x lg:divide-y-0">
                <div>
                    <ul className="divide-y divide-ink-100">
                        {items.map((p) => (
                            <li key={p.id} className="flex gap-3 px-4 py-4">
                                <Avatar name={p.author} />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-baseline gap-x-2">
                                        <span className="text-[13px] font-semibold text-ink-900">{p.author}</span>
                                        {p.role === 'Lecturer' && <Badge tone="sky">Lecturer</Badge>}
                                        <span className="text-[11.5px] text-ink-400">{p.time}</span>
                                    </div>
                                    {p.replyTo && (
                                        <p className="mt-1 text-[11.5px] text-ink-400">
                                            In reply to: {p.replyTo}
                                        </p>
                                    )}
                                    <p className="mt-1.5 text-[13.5px] leading-relaxed text-ink-700">{p.body}</p>
                                </div>
                            </li>
                        ))}
                        {!items.length && <li className="px-4 py-4 text-sm">No posts to display.</li>}
                    </ul>
                    <form key={group.id} className="border-t border-ink-100 p-4" onSubmit={postToGroup}>
                        <textarea
                            ref={composer}
                            className="input min-h-[84px] w-full resize-y"
                            name="post"
                            aria-label="Write to your group"
                            required
                            placeholder="Write to your group"
                        />
                        <div className="mt-2 flex items-center justify-between gap-3">
                            <span className="text-[11.5px] text-ink-400">
                                Visible to the {group.members.length} group members and the teaching staff.
                            </span>
                            <button className="btn btn-primary btn-sm">Post</button>
                        </div>
                    </form>
                </div>
                <div className="space-y-4 p-4">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-ink-400">
                            Members
                        </p>
                        <ul className="mt-2 space-y-1.5">
                            {group.members.map((member) => (
                                <li key={member} className="flex items-center gap-2 text-[13px] text-ink-700">
                                    <Avatar name={member} />
                                    <span className="truncate">{member}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div className="border-t border-ink-100 pt-3">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-ink-400">
                            Group task
                        </p>
                        <p className="mt-1.5 text-[13px] leading-relaxed text-ink-700">{group.task}</p>
                        {group.due && (
                            <p className="mt-1.5 text-[12px] text-ink-500">Due {group.due}</p>
                        )}
                    </div>
                    <div className="border-t border-ink-100 pt-3">
                        <h3
                            ref={files}
                            tabIndex={-1}
                            className="scroll-mt-20 text-[11px] font-semibold uppercase tracking-[0.08em] text-ink-400"
                        >
                            Shared files
                        </h3>
                        {group.files?.length ? (
                            <ul className="mt-2 space-y-1.5">
                                {group.files.map((name) => (
                                    <li
                                        key={name}
                                        className="flex items-center gap-2 text-[12.5px] text-ink-700"
                                    >
                                        <Icon name="document" className="h-4 w-4 text-ink-400" />
                                        <span className="min-w-0 flex-1 truncate">{name}</span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-2 text-[12.5px] text-ink-700">
                                {group.sharedFiles} shared files
                            </p>
                        )}
                    </div>
                </div>
            </div>
        </Card>
    );
}
