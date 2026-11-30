<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\CommunicationDeskFixtures;
use Tests\TestCase;

/**
 * The communication desk hands records over to their owning surfaces instead
 * of shipping a second copy of a read model. Each hand-off must be offered only
 * to an actor that surface will actually admit, and must audit what it changes.
 */
final class AdminCommunicationHandoffTest extends TestCase
{
    use AcademicAccess, CommunicationDeskFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDeskCampus();
    }

    public function test_the_desk_links_the_recovery_queue_only_for_an_operator_it_admits(): void
    {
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

        $this->academicUser();
        $this->get('/admin/communication')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('deliveries')
                ->where('links.deliveryFailures', null));
        $this->get('/community/delivery-failures')->assertForbidden();

        $this->academicUser('ict_admin');
        $this->get('/admin/communication')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('deliveries')
                ->where('links.deliveryFailures', '/community/delivery-failures'));
        $this->get('/community/delivery-failures')->assertOk()->assertSee('SMTP_TIMEOUT');
    }

    public function test_a_retry_of_a_failed_notice_stays_on_the_recovery_queue(): void
    {
        $delivery = $this->failedDelivery();

        $this->academicUser('ict_admin');
        $this->post(route('community.delivery.retry', $delivery))->assertRedirect();

        $this->assertSame('pending', $delivery->fresh()->status->value);
        $this->assertSame(1, AuditLog::where('action', 'community.delivery.retried')
            ->where('subject_key', AuditLog::subject($delivery))
            ->count());
    }

    public function test_the_moderation_link_the_desk_offers_is_gated_and_audited(): void
    {
        $this->withoutVite();
        $this->artisan('authority:grant', [
            'user' => $this->teacher->id,
            'role' => 'institutional_admin',
            'scope' => 'institution',
        ])->assertSuccessful();
        $this->actingAs($this->teacher->fresh())->withSession(['security.mfa_user' => $this->teacher->id]);
        $forum = $this->openForum();
        $post = $forum->posts()->sole();

        $this->get('/admin/communication')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('forums.0.moderate', '/community/forums/'.$forum->id)
            ->where('threads.hidden', 0));

        $this->patch(route('community.hide', [$forum, $post]))->assertRedirect();
        $this->assertSame('hidden', $post->fresh()->moderation_state->value);
        $this->assertSame(1, AuditLog::where('action', 'community.post.hidden')
            ->where('actor_id', $this->teacher->id)
            ->where('subject_key', 'posts:'.$post->id)
            ->count());

        $this->academicUser();
        $this->patch(route('community.hide', [$forum, $post]))->assertForbidden();
        $this->assertSame(1, AuditLog::where('action', 'community.post.hidden')->count());
    }

    private function failedDelivery(): NotificationDelivery
    {
        $notification = Notification::forceCreate([
            'recipient_id' => $this->teacher->id,
            'event_key' => 'announcement.published',
            'body' => 'Campus closes at noon.',
            'created_at' => now(),
        ]);

        return NotificationDelivery::forceCreate([
            'notification_id' => $notification->id,
            'channel' => 'email',
            'status' => 'failed',
            'attempt_count' => 3,
            'next_attempt_at' => now(),
            'last_error_code' => 'SMTP_TIMEOUT',
        ]);
    }
}
