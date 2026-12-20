<?php

namespace Tests\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The three records the learner's communication screen is built out of: a forum on an offering, a post on a
 * forum, and a private message between two accounts. Written straight to the tables because the screen only
 * reads them, and the doors that create them belong to the community suite.
 */
trait BuildsCommunication
{
    protected function forum(string $offering, string $title, ?string $group = null): string
    {
        return $this->record('forums', ['offering_id' => $offering, 'group_id' => $group, 'title' => $title]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function publish(string $forum, string $body, ?string $parent = null, ?CarbonInterface $at = null, string $state = 'visible', array $extra = []): string
    {
        return $this->record('posts', array_merge([
            'forum_id' => $forum,
            'parent_id' => $parent,
            'body' => $body,
            'author_id' => $this->staffId(),
            'moderation_state' => $state,
            'posted_at' => $at ?? now(),
        ], $extra));
    }

    protected function message(string $from, string $to, string $body, int $hours): string
    {
        return $this->record('private_messages', [
            'sender_id' => $from, 'recipient_id' => $to, 'body' => $body, 'sent_at' => now()->subHours($hours),
        ]);
    }

    /** A study group on an offering, with the learners entered on it. */
    protected function studyGroup(string $offering, string $name, string ...$enrolments): string
    {
        $group = $this->record('study_groups', ['offering_id' => $offering, 'name' => $name]);

        foreach ($enrolments as $enrolment) {
            $this->record('group_members', ['group_id' => $group, 'enrolment_id' => $enrolment]);
        }

        return $group;
    }

    protected function staffId(): string
    {
        return (string) User::where('email', 'lecturer@demo.example.test')->value('id');
    }
}
