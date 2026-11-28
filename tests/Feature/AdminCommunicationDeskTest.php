<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Forum;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\Offering;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AdminCommunicationDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->teacher = User::whereEmail('lecturer@demo.example.test')->firstOrFail();
    }

    public function test_the_desk_reads_announcements_forums_and_delivery_health(): void
    {
        $this->academicUser();
        Announcement::forceCreate([
            'author_id' => $this->teacher->id,
            'body' => 'Semester registration closes on Friday.',
            'published_at' => now(),
        ]);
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
        $notification = Notification::forceCreate([
            'recipient_id' => $this->teacher->id,
            'event_key' => 'assessment.published',
            'body' => 'Marks released',
            'created_at' => now(),
        ]);
        NotificationDelivery::forceCreate([
            'notification_id' => $notification->id,
            'channel' => 'email',
            'status' => 'failed',
            'attempt_count' => 3,
            'next_attempt_at' => now(),
            'last_error_code' => 'SMTP_TIMEOUT',
        ]);

        $this->get('/admin/communication')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Communication')
            ->has('announcements', 1)
            ->where('announcements.0.scope', 'Institution')
            ->where('announcements.0.author', $this->teacher->full_name)
            ->has('forums', 1)
            ->where('forums.0.title', 'Week 3 questions')
            ->where('forums.0.posts', 1)
            ->where('deliveries.failed', 1)
            ->where('deliveries.failures.0.error', 'SMTP_TIMEOUT')
            ->where('store', '/admin/communication/announcements'));
    }

    public function test_an_administrator_publishes_an_institution_announcement(): void
    {
        $admin = $this->academicUser();

        $this->post('/admin/communication/announcements', ['body' => 'Campus closes at noon.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/communication');

        $announcement = Announcement::sole();
        $this->assertNull($announcement->offering_id);
        $this->assertSame($admin->id, $announcement->author_id);
        $this->assertSame('Campus closes at noon.', $announcement->body);
        $this->assertNotNull($announcement->published_at);
    }

    public function test_blank_announcements_are_rejected(): void
    {
        $this->academicUser();

        $this->post('/admin/communication/announcements', ['body' => ''])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_people_without_communication_authority_cannot_read_or_publish(): void
    {
        $this->academicUser('examination_officer');

        $this->get('/admin/communication')->assertForbidden();
        $this->post('/admin/communication/announcements', ['body' => 'Campus closes at noon.'])
            ->assertForbidden();

        $this->assertDatabaseCount('announcements', 0);
    }
}
