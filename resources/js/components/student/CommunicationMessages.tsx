import { useState, type ReactNode } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Card } from '@/components/ui/layout/Card';
import type { MessageBubble, MessageThread } from '@/types/student/communication';

const TITLE = 'Messages';
const SUBTITLE = 'Conversations with your lecturers and classmates';

/** The writing door the pair share, or nothing: a learner with no shared course has no board to post to. */
function threadDoor(thread: MessageThread): ReactNode {
    if (thread.href === null) {
        return null;
    }

    return (
        <Action
            size="sm"
            icon="send"
            href={thread.href}
        >
            Write on the course board
        </Action>
    );
}

/** One message. The speaker is named in words, so whose line it is never rests on the tint alone. */
function Bubble({ bubble, peer }: { bubble: MessageBubble; peer: string }) {
    const panel = bubble.mine ? 'border-brand-200 bg-brand-50/60' : 'border-ink-100 bg-ink-50/60';

    return (
        <li className={bubble.mine ? 'flex justify-end' : 'flex'}>
            <div className={`max-w-[85%] rounded-xl border px-3.5 py-3 ${panel}`}>
                <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-ink-700">{bubble.body}</p>
                <p className="mt-2 text-[11px] text-ink-400">
                    {bubble.mine ? 'You' : peer}
                    {' · '}
                    {bubble.at}
                </p>
            </div>
        </li>
    );
}

/** The conversation chooser. The newest one is open on arrival, and choosing is keyboard-operable. */
function ThreadChoice({ thread, active, onPick }: {
    thread: MessageThread;
    active: boolean;
    onPick: (id: string) => void;
}) {
    const edge = active ? 'border-brand-500 bg-ink-50' : 'border-transparent';

    return (
        <li>
            <button
                type="button"
                aria-pressed={active}
                onClick={() => onPick(thread.id)}
                className={`flex w-full items-start gap-3 border-l-2 px-4 py-3 text-left ${edge}`}
            >
                <span className="min-w-0 flex-1">
                    <span className="flex items-center justify-between gap-2">
                        <span className="truncate text-[13px] font-medium text-ink-800">{thread.peer}</span>
                        <span className="shrink-0 text-[11px] text-ink-400">{thread.at}</span>
                    </span>
                    <span className="mt-0.5 block truncate text-[12.5px] text-ink-600">{thread.preview}</span>
                </span>
            </button>
        </li>
    );
}

export function CommunicationMessages({ threads }: { threads: readonly MessageThread[] }) {
    const [chosen, setChosen] = useState('');
    const open = threads.find((thread) => thread.id === chosen) ?? threads[0];

    if (!open) {
        return (
            <Card bodyClassName="p-0">
                <EmptyState
                    icon="mail"
                    title="No messages yet"
                    description="A private message from a lecturer or a classmate opens the conversation it belongs to here."
                />
            </Card>
        );
    }

    return (
        <Card
            title={TITLE}
            subtitle={SUBTITLE}
            actions={threadDoor(open)}
            bodyClassName="p-0"
        >
            <div className="grid grid-cols-1 lg:grid-cols-[320px_minmax(0,1fr)]">
                <ul className="divide-y divide-ink-100 border-b border-ink-100 lg:border-b-0 lg:border-r">
                    {threads.map((thread) => (
                        <ThreadChoice
                            key={thread.id}
                            thread={thread}
                            active={thread.id === open.id}
                            onPick={setChosen}
                        />
                    ))}
                </ul>
                <div className="min-w-0 p-5">
                    <h3 className="text-[14px] font-semibold text-ink-900">{open.peer}</h3>
                    <ol className="mt-5 space-y-3">
                        {open.messages.map((bubble) => (
                            <Bubble
                                key={bubble.id}
                                bubble={bubble}
                                peer={open.peer}
                            />
                        ))}
                    </ol>
                </div>
            </div>
        </Card>
    );
}
