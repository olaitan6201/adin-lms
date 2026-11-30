<?php

namespace Tests\Support;

use App\Models\Announcement;
use App\Models\Forum;
use App\Models\Offering;
use App\Models\Post;
use App\Models\PrivateMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AuthoritySeeder;
use Database\Seeders\DemoCampusSeeder;
use Database\Seeders\DemoStaffAuthoritySeeder;

/**
 * The demo campus records the communication desk reads: an offering, its
 * lecturer, a forum with one visible root post and an institution notice.
 */
trait CommunicationDeskFixtures
{
    private Offering $offering;

    private User $teacher;

    private function seedDeskCampus(): void
    {
        $this->seed(AuthoritySeeder::class);
        $this->seed(DemoCampusSeeder::class);
        $this->seed(DemoStaffAuthoritySeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->teacher = User::whereEmail('lecturer@demo.example.test')->firstOrFail();
    }

    /** @return Forum A forum with exactly one visible root post. */
    private function openForum(): Forum
    {
        $forum = Forum::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'Week 3 questions',
        ]);
        Post::forceCreate([
            'forum_id' => $forum->id,
            'author_id' => $this->teacher->id,
            'body' => 'Bring your ledger workings.',
            'posted_at' => now(),
            'moderation_state' => 'visible',
        ]);

        return $forum;
    }

    private function publishedNotice(): void
    {
        Announcement::forceCreate([
            'author_id' => $this->teacher->id,
            'body' => 'Semester registration closes on Friday.',
            'published_at' => now(),
        ]);
    }

    private function message(User $sender, User $recipient, string $body): void
    {
        PrivateMessage::forceCreate([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'body' => $body,
            'sent_at' => now(),
        ]);
    }

    /** Formats a timestamp exactly as the desk read model does. */
    private function stamp(mixed $moment): string
    {
        return CarbonImmutable::parse($moment)
            ->timezone(config('app.timezone'))
            ->format('d M Y H:i');
    }
}
