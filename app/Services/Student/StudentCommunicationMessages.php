<?php

namespace App\Services\Student;

use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\Community\CommunityAudience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The learner's private messages, grouped into the conversation each one belongs to. There is no subject
 * column and no read marker on the table, so a conversation is stated by its other participant, its newest
 * line and the messages the two of them have exchanged — nothing the schema cannot say.
 */
final class StudentCommunicationMessages
{
    public function __construct(private readonly CommunityAudience $audience) {}

    /**
     * @param  array{ids: list<string>}  $scope
     * @return list<array<string, mixed>> newest conversation first
     */
    public function build(User $user, array $scope): array
    {
        $sent = PrivateMessage::where('sender_id', $user->id)
            ->orWhere('recipient_id', $user->id)
            ->orderBy('sent_at')
            ->orderBy('id')
            ->get(['id', 'sender_id', 'recipient_id', 'body', 'sent_at']);

        if ($sent->isEmpty()) {
            return [];
        }

        $threads = [];
        $newest = [];
        $line = 0;

        foreach ($sent as $message) {
            $peer = $message->sender_id === $user->id ? $message->recipient_id : $message->sender_id;
            $threads[$peer][] = $this->bubble($message, $user->id);
            // The rows arrive oldest first, so the highest line written for a peer is their newest one.
            $newest[$peer] = ['line' => $line, 'at' => $this->stamp($message->sent_at), 'body' => $message->body];
            $line++;
        }

        $names = User::whereIn('id', array_keys($threads))->pluck('full_name', 'id')->all();
        $doors = $this->doors($user, $scope, array_keys($threads));
        $conversations = [];

        uasort($newest, fn (array $earlier, array $later): int => $later['line'] <=> $earlier['line']);

        foreach ($newest as $peer => $latest) {
            $conversations[] = [
                'id' => $peer,
                'peer' => $names[$peer] ?? 'A former member',
                'preview' => $this->preview((string) $latest['body']),
                'at' => $latest['at'],
                'href' => $doors[$peer] ?? null,
                'messages' => $threads[$peer],
            ];
        }

        return $conversations;
    }

    /** @return array{id: string, mine: bool, body: string, at: string} */
    private function bubble(PrivateMessage $message, string $userId): array
    {
        return [
            'id' => $message->id,
            'mine' => $message->sender_id === $userId,
            'body' => (string) $message->body,
            'at' => $this->stamp($message->sent_at),
        ];
    }

    /**
     * A learner writes from a course board, and a board only offers the people who share that course. The
     * first registered course the pair both belong to is the door; a person met outside every course of
     * this learner keeps no door rather than a form that would refuse them.
     *
     * @param  list<string>  $peers
     * @return array<string, string>
     */
    private function doors(User $user, array $scope, array $peers): array
    {
        if (! Route::has('community.board')) {
            return [];
        }

        $shared = [];

        foreach ($scope['ids'] as $offering) {
            $members = $this->audience->members($offering)->whereIn('id', $peers)->pluck('id')->all();

            foreach ($members as $peer) {
                $shared[$peer] ??= route('community.board', $offering, false);
            }
        }

        return $shared;
    }

    /** The prototype's preview line: the first line of the newest message. */
    private function preview(string $body): string
    {
        return Str::limit(trim(Str::before($body, "\n")), 90);
    }

    private function stamp(mixed $sentAt): string
    {
        return Carbon::parse((string) $sentAt)
            ->timezone(config('app.timezone'))
            ->format('j M, H:i');
    }
}
