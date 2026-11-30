<?php

namespace App\Services\Admin;

use App\Enums\PostModerationState;
use App\Models\Post;
use App\Models\PrivateMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reads for the communication desk panels the prototype scopes to a person:
 * the private message threads the actor belongs to and the recent forum
 * threads under moderation. Nothing here widens visibility beyond the actor.
 */
final class CommunicationThreads
{
    /**
     * @return list<array{id: string, peer: string, count: int, updated: string, messages: list<array{id: string, body: string, author: string, mine: bool, sent_at: string>}}>
     */
    public function conversations(User $actor): array
    {
        $messages = PrivateMessage::query()
            ->with(['sender:id,full_name', 'recipient:id,full_name'])
            ->where(fn ($query) => $query
                ->where('sender_id', $actor->id)
                ->orWhere('recipient_id', $actor->id))
            ->orderByDesc('sent_at')
            ->limit(50)
            ->get();

        return $messages
            ->groupBy(fn (PrivateMessage $message): string => $this->peerId($message, $actor))
            ->map(fn (Collection $thread, string $peerId): array => [
                'id' => $peerId,
                'peer' => $this->peerName($thread->first(), $actor),
                'count' => $thread->count(),
                'updated' => $this->moment($thread->first()?->sent_at, 'No messages'),
                'messages' => $thread->reverse()
                    ->map(fn (PrivateMessage $message): array => [
                        'id' => $message->id,
                        'body' => $message->body,
                        'author' => $message->sender?->full_name ?? 'Unknown sender',
                        'mine' => $message->sender_id === $actor->id,
                        'sent_at' => $this->moment($message->sent_at, 'No timestamp'),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{list: list<array<string, mixed>>, hidden: int}
     */
    public function recent(): array
    {
        $roots = Post::query()
            ->with(['author:id,full_name', 'forum:id,title'])
            ->whereNull('parent_id')
            ->where('moderation_state', PostModerationState::Visible->value)
            ->orderByDesc('posted_at')
            ->limit(15)
            ->get();

        $replies = Post::query()
            ->selectRaw('parent_id, count(*) as total, max(posted_at) as latest')
            ->whereIn('parent_id', $roots->modelKeys())
            ->groupBy('parent_id')
            ->get()
            ->keyBy('parent_id');

        return [
            'list' => $roots
                ->map(function (Post $root) use ($replies): array {
                    $stat = $replies->get($root->id);

                    return [
                        'id' => $root->id,
                        'title' => Str::limit($this->excerpt($root->body), 80),
                        'forum' => $root->forum?->title ?? 'Removed forum',
                        'author' => $root->author?->full_name ?? 'Unknown author',
                        'replies' => (int) ($stat?->total ?? 0),
                        'updated' => $this->moment($stat?->latest ?? $root->posted_at, 'No activity'),
                        'open' => $root->forum_id === null
                            ? null
                            : route('community.discussion', $root->forum_id, absolute: false),
                    ];
                })
                ->all(),
            'hidden' => Post::query()
                ->where('moderation_state', PostModerationState::Hidden->value)
                ->count(),
        ];
    }

    private function peerId(PrivateMessage $message, User $actor): string
    {
        return $message->sender_id === $actor->id ? $message->recipient_id : $message->sender_id;
    }

    private function peerName(?PrivateMessage $message, User $actor): string
    {
        if ($message === null) {
            return 'Unknown correspondent';
        }

        $peer = $message->sender_id === $actor->id ? $message->recipient : $message->sender;

        return $peer?->full_name ?? 'Unknown correspondent';
    }

    private function excerpt(string $body): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($body));
    }

    private function moment(mixed $moment, string $fallback): string
    {
        if ($moment === null) {
            return $fallback;
        }

        return CarbonImmutable::parse($moment)
            ->timezone(config('app.timezone'))
            ->format('d M Y H:i');
    }
}
