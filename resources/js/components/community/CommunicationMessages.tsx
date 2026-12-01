import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import type { ConversationRow, MessageRow } from './CommunicationTypes';

export function MessagesPanel({ conversations, inboxUrl }: {
    conversations: ConversationRow[];
    inboxUrl: string;
}) {
    const [chosen, setChosen] = useState<string | null>(null);
    const active = conversations.find((row) => row.id === chosen) ?? conversations[0] ?? null;

    function choose(id: string): void {
        setChosen(id);
    }

    return (
        <Card
            title="Messages"
            subtitle="Private conversations you appear in, newest message first"
            bodyClassName="p-0"
            actions={(
                <Action size="sm" href={inboxUrl}>
                    Answer in your inbox
                </Action>
            )}
        >
            <div className="grid grid-cols-1 lg:grid-cols-[320px_1fr]">
                <ul data-scroll className="divide-y divide-ink-100 border-b border-ink-100 lg:border-b-0 lg:border-r">
                    {conversations.length === 0 && (
                        <li className="px-4 py-6 text-[13px] text-ink-500">
                            You have no private messages yet.
                        </li>
                    )}
                    {conversations.map((row) => (
                        <ConversationButton
                            key={row.id}
                            row={row}
                            selected={row.id === active?.id}
                            choose={choose}
                        />
                    ))}
                </ul>
                <div className="min-w-0 space-y-4 p-5">
                    {active === null ? (
                        <p className="text-[13px] text-ink-500">
                            Select a conversation to read it. Only messages you sent or received are listed here.
                        </p>
                    ) : (
                        <>
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="truncate text-[14px] font-semibold text-ink-900">
                                        {active.peer}
                                    </p>
                                    <p className="mt-0.5 text-[12.5px] text-ink-500">
                                        {`${active.count} messages · last ${active.updated}`}
                                    </p>
                                </div>
                            </div>
                            <ul className="space-y-3">
                                {active.messages.map((message) => (
                                    <MessageBubble key={message.id} message={message} />
                                ))}
                            </ul>
                            <Note tone="sky">
                                Private messaging needs an offering context, so replies are written from your
                                inbox rather than this institutional desk.
                            </Note>
                        </>
                    )}
                </div>
            </div>
        </Card>
    );
}

function ConversationButton({ row, selected, choose }: {
    row: ConversationRow;
    selected: boolean;
    choose: (id: string) => void;
}) {
    const preview = row.messages[row.messages.length - 1]?.body ?? '';

    return (
        <li>
            <button
                type="button"
                onClick={() => choose(row.id)}
                aria-current={selected ? 'true' : undefined}
                className={`flex w-full items-start gap-3 border-l-2 px-4 py-3 text-left transition-colors ${selected ? 'border-brand-500 bg-ink-50' : 'border-transparent hover:bg-ink-50/70'}`}
            >
                <span className="min-w-0 flex-1">
                    <span className="flex items-center justify-between gap-2">
                        <span className="truncate text-[13px] font-medium text-ink-800">{row.peer}</span>
                        <span className="shrink-0 text-[11px] text-ink-400">{row.updated}</span>
                    </span>
                    <span className="mt-0.5 block truncate text-[12.5px] text-ink-600">{preview}</span>
                    <span className="mt-0.5 block text-[11.5px] text-ink-400">
                        {`${row.count} messages`}
                    </span>
                </span>
            </button>
        </li>
    );
}

function MessageBubble({ message }: { message: MessageRow }) {
    return (
        <li className={message.mine ? 'ml-8 rounded-xl border border-brand-200 bg-brand-50/60 p-3.5' : 'rounded-xl border border-ink-100 bg-ink-50/60 p-3.5'}>
            <p className="text-[13px] leading-relaxed text-ink-700">{message.body}</p>
            <p className="mt-2 text-[11px] text-ink-400">{`${message.author} · ${message.sent_at}`}</p>
        </li>
    );
}
