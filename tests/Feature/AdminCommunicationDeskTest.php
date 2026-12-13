<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\Support\CommunicationDeskFixtures;
use Tests\TestCase;

final class AdminCommunicationDeskTest extends TestCase
{
    use AcademicAccess, CommunicationDeskFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDeskCampus();
    }

    public function test_the_desk_reads_the_prototype_panels_with_server_owned_columns(): void
    {
        $this->academicUser();
        $this->publishedNotice();
        $forum = $this->openForum();
        $postedAt = $forum->posts()->sole()->posted_at;

        $this->get('/admin/communication')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Communication')
            ->where('columns.forums', ['Forum', 'Threads', 'Posts', 'Last activity', ''])
            ->where('columns.threads', ['Thread', 'Author', 'Replies', 'Updated', ''])
            ->where('columns.groups', ['Group', 'Members', 'Forums', 'Posts', 'Last activity'])
            ->where('columns.announcements', ['Notice', 'Audience', 'Date', 'Status'])
            ->has('forums', 1)
            ->where('forums.0.title', 'Week 3 questions')
            ->where('forums.0.threads', 1)
            ->where('forums.0.posts', 1)
            ->where('forums.0.last_post', $this->stamp($postedAt))
            ->where('forums.0.moderate', null)
            ->has('threads.list', 1)
            ->where('threads.list.0.forum', 'Week 3 questions')
            ->where('threads.hidden', 0)
            ->has('groups')
            ->has('messages', 0)
            ->has('announcements', 1)
            ->where('announcements.0.scope', 'Institution')
            ->where('announcements.0.author', $this->teacher->full_name)
            ->missing('deliveries')
            ->where('store', '/admin/communication/announcements'));
    }

    public function test_the_messages_panel_reads_only_the_actors_own_threads(): void
    {
        $actor = $this->academicUser();
        $colleague = User::factory()->create();
        $this->message($this->teacher, $actor, 'Marks will be posted on the board.');
        $this->message($this->teacher, $colleague, 'A thread between two other people.');

        $this->get('/admin/communication')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('messages', 1)
                ->where('messages.0.peer', $this->teacher->full_name)
                ->where('messages.0.count', 1)
                ->where('messages.0.messages.0.body', 'Marks will be posted on the board.')
                ->where('messages.0.messages.0.mine', false))
            ->assertDontSee('A thread between two other people.');
    }

    public function test_an_administrator_publishes_an_institution_announcement(): void
    {
        $admin = $this->academicUser();

        $this->post('/admin/communication/announcements', ['title' => 'Campus closure', 'body' => 'Campus closes at noon.'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/communication');

        $announcement = Announcement::sole();
        $this->assertNull($announcement->offering_id);
        $this->assertSame($admin->id, $announcement->author_id);
        $this->assertSame('Campus closure', $announcement->title);
        $this->assertSame('Campus closes at noon.', $announcement->body);
        $this->assertNotNull($announcement->published_at);

        $this->post('/admin/communication/announcements', ['body' => 'Library opens late.'])
            ->assertSessionHasNoErrors();
        $this->assertNull(Announcement::latest('id')->firstOrFail()->title);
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
