import { MessageComposer } from './MessageComposer';

import { useRef, type FormEvent } from 'react';
import { Avatar } from '@/components/registry/people/Person';
import { Action } from '@/components/ui/controls/Action';
import type { useConversations } from './useConversations';
import { Send } from 'lucide-react';
import { Card } from '@/components/ui/layout/Card';
import type { Conversation } from '@/types/community/communication';

type MessagesProps = {
    inbox: ReturnType<typeof useConversations>;
    recipients: Conversation[];
    composing: boolean;
    close: () => void;
};

export function Messages({ inbox, recipients, composing, close }: MessagesProps) {
    const { messages, thread, open, send, reply } = inbox;
    const composer = useRef<HTMLInputElement>(null);

    function submitReply(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!thread) {
            return;
        }

        const body = String(new FormData(event.currentTarget).get('body')).trim();
        if (!body) {
            return;
        }

        reply(thread.id, body);
        event.currentTarget.reset();
    }

    return (
        <Card title="Messages" subtitle="Sample conversations. Messages and replies stay in this workspace and are not delivered." bodyClassName="p-0">
            <div className="grid grid-cols-1 lg:grid-cols-[320px_1fr]">
                <ul className="divide-y divide-ink-100 border-b border-ink-100 lg:border-b-0 lg:border-r">
                    {messages.map((m) => (
                        <li key={m.id}>
                            <button
                                className={`flex w-full items-start gap-3 border-l-2 px-4 py-3 text-left ${thread?.id === m.id ? 'border-brand-500 bg-ink-50' : 'border-transparent hover:bg-ink-50/70'}`}
                                onClick={() => open(m.id)}
                            >
                                <Avatar name={m.name} />
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="truncate text-[13px] font-medium text-ink-800">{m.name}</span>
                                        <span className="shrink-0 text-[11px] text-ink-400">{m.time}</span>
                                    </span>
                                    <span className="mt-0.5 block truncate text-[12.5px] text-ink-600">{m.subject}</span>
                                    <span className="mt-0.5 block truncate text-[11.5px] text-ink-400">{m.preview}</span>
                                </span>
                                {m.unread > 0 && (
                                    <span className="mt-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-600 px-1 text-[10px] font-bold text-white">
                                        {m.unread}
                                    </span>
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
                {thread ? (
                    <section className="min-w-0 space-y-4 p-5">
                        <div className="flex items-start justify-between gap-3">
                            <div className="flex min-w-0 items-center gap-3">
                                <Avatar name={thread.name} large />
                                <h2 className="min-w-0 text-sm font-semibold">
                                    {thread.name}
                                    <small className="mt-0.5 block text-[12.5px] font-normal text-ink-500">
                                        {thread.subject}
                                    </small>
                                </h2>
                            </div>
                            <Action
                                variant="primary"
                                size="sm"
                                icon="send"
                                onClick={() => composer.current?.focus()}
                            >
                                Reply
                            </Action>
                        </div>
                        <div className="mt-5 space-y-3">
                            {thread.conversation.map((post, i) => (
                                <p
                                    key={i}
                                    className={`rounded-xl border p-3.5 text-[13px] leading-relaxed text-ink-700 ${post.mine ? 'ml-8 border-brand-200 bg-brand-50/60' : 'border-ink-100 bg-ink-50/60'}`}
                                >
                                    {post.body}
                                    <small className="mt-2 block text-[11px] text-ink-400">{post.time}</small>
                                </p>
                            ))}
                        </div>
                        <form key={thread.id} className="mt-5 flex gap-2" onSubmit={submitReply}>
                            <input
                                ref={composer}
                                className="input min-w-0 flex-1"
                                required
                                pattern=".*\S.*"
                                aria-label="Write a message"
                                placeholder="Write a message"
                                name="body"
                            />
                            <button className="btn btn-primary" aria-label="Send message">
                                <Send size={16} />
                            </button>
                        </form>
                    </section>
                ) : (
                    <p className="p-5 text-sm">No conversations yet.</p>
                )}
            </div>
            {composing && <MessageComposer {...{ recipients, close, send }} />}
        </Card>
    );
}
