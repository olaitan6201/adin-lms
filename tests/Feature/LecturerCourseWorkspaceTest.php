<?php

namespace Tests\Feature;

use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerWorkspace;
use Tests\TestCase;

class LecturerCourseWorkspaceTest extends TestCase
{
    use BuildsLecturerWorkspace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_redirected_and_other_lecturers_are_forbidden(): void
    {
        $fixture = $this->workspaceFixture();
        $url = '/lecturer/courses/'.$fixture['offering']->id;

        $this->get($url)->assertRedirect(route('login'));
        $this->withSession(['security.mfa_user' => $fixture['stranger']->id])
            ->actingAs($fixture['stranger'])
            ->get($url)
            ->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_workspace_renders_the_allocated_offering_from_live_records(): void
    {
        $fixture = $this->workspaceFixture();
        $page = $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/courses/'.$fixture['offering']->id);

        $page->assertOk();
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('Lecturer/CourseWorkspace'));
        $workspace = $page->inertiaProps('workspace');

        $this->assertSame([
            'header', 'links', 'defaults', 'counts', 'overview', 'content', 'resources',
            'gradebook', 'attendance', 'discussion', 'note',
        ], array_keys($workspace));
        $this->assertSame('CRS101 · 2026/2027 · Semester 1', $workspace['header']['eyebrow']);
        $this->assertSame('Algorithmic Thinking', $workspace['header']['title']);
        $this->assertSame(['Online', '4 students', '1 of 2 modules published'], $workspace['header']['meta']);
        $this->assertSame(['content' => 2, 'resources' => 1], $workspace['counts']);
    }

    public function test_only_the_surviving_tabs_are_accepted_and_removed_ones_fall_back(): void
    {
        $fixture = $this->workspaceFixture();
        $url = '/lecturer/courses/'.$fixture['offering']->id;

        foreach (['gradebook', 'attendance'] as $removed) {
            $this->withSession(['security.mfa_user' => $fixture['user']->id])
                ->actingAs($fixture['user']->fresh())
                ->get($url.'?tab='.$removed)
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                    ->component('Lecturer/CourseWorkspace')
                    ->where('tab', null));
        }

        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get($url.'?tab=content')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('tab', 'content'));
    }

    public function test_content_resources_and_assignments_carry_the_live_records(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);
        $tiles = array_column($workspace['overview']['tiles'], 'value', 'label');

        $this->assertSame(['Enrolled students' => '4', 'Published modules' => '1 of 2', 'Resources' => '1', 'Assignments' => '1'], $tiles);
        $this->assertSame(['Week 1 foundations', 'Week 2 practice'], array_column($workspace['content'], 'title'));
        $this->assertSame(['published', 'draft'], array_column($workspace['content'], 'state'));
        $this->assertSame(['Published', 'Draft'], array_column($workspace['content'], 'stateLabel'));
        $this->assertSame(['Course notes'], array_column($workspace['resources'], 'title'));
        $this->assertSame(['published'], array_column($workspace['resources'], 'state'));

        $material = LearningMaterial::query()->firstOrFail();
        $this->assertSame(
            route('lecturer.courses.resources.show', ['offering' => $fixture['offering']->id, 'material' => $material->id], false),
            $workspace['resources'][0]['detail'],
        );
        $this->assertSame(
            route('lecturer.courses.lessons.show', ['offering' => $fixture['offering']->id, 'lesson' => $workspace['content'][0]['id']], false),
            $workspace['content'][0]['edit'],
        );
        $this->assertSame(
            route('lecturer.courses', [], false),
            $workspace['links']['courses'],
        );
        $this->assertSame(
            route('learning.index', ['offering' => $fixture['offering']->id], false).'?preview=1',
            $workspace['links']['preview'],
        );
        $this->assertSame(
            route('lecturer.courses.assignments.index', $fixture['offering'], false),
            $workspace['links']['assignments'],
        );
        $this->assertSame(
            route('lecturer.gradebook.show', $fixture['offering'], false),
            $workspace['links']['gradebook'],
        );
        $this->assertSame(
            route('lecturer.attendance.show', $fixture['offering'], false),
            $workspace['links']['attendance'],
        );
        $this->assertSame(3, $workspace['defaults']['position']);
    }

    public function test_overview_reports_progress_attention_roster_and_the_forum_destination(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);
        $overview = $workspace['overview'];
        $progress = array_column($overview['progress'], 'value', 'label');

        $this->assertSame(13, $progress['Material completed by students']);
        $this->assertSame(75, $progress['Assignment submission rate']);
        $this->assertSame(50, $progress['Attendance']);
        $this->assertSame(['alert', 'clipboard', 'users'], array_column($overview['attention'], 'icon'));
        $this->assertSame('1 module is still in draft', $overview['attention'][0]['title']);
        $this->assertSame('2 submissions are waiting for a score', $overview['attention'][1]['title']);
        $this->assertSame(
            route('lecturer.courses.assignments.index', $fixture['offering'], false),
            $overview['attention'][1]['href'],
        );
        $this->assertArrayNotHasKey('tab', $overview['attention'][1]);
        $this->assertSame('2 students are below 60% attendance', $overview['attention'][2]['title']);
        $this->assertSame(
            route('lecturer.attendance.show', $fixture['offering'], false),
            $overview['attention'][2]['href'],
        );
        $this->assertArrayNotHasKey('tab', $overview['attention'][2]);
        $this->assertSame(4, $overview['students']['total']);
        $this->assertCount(4, $overview['students']['rows']);
        $completed = array_column($overview['students']['rows'], 'completion');
        sort($completed);
        $this->assertSame([0, 0, 0, 50], $completed);
        $this->assertSame([
            'Delivery mode' => 'Online',
            'Offering status' => 'Published',
            'Term' => '2026/2027',
            'Section' => 'A',
            'Enrolled students' => '4',
        ], array_column($overview['details'], 'value', 'label'));
        $this->assertSame(route('community.board', $fixture['offering'], false), $workspace['discussion']['href']);
    }

    public function test_gradebook_and_attendance_expose_marks_without_officer_links(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);

        $columns = array_column($workspace['gradebook']['columns'], 'title');
        $this->assertSame(['Algorithms portfolio', 'Algorithms final'], $columns);
        $this->assertCount(4, $workspace['gradebook']['rows']);
        $this->assertArrayNotHasKey('evidence', $workspace['gradebook']['rows'][0]);
        $this->assertArrayNotHasKey('sheet', $workspace['gradebook']['rows'][0]);

        $this->assertSame(50, $workspace['attendance']['percentage']);
        $held = collect($workspace['attendance']['rows'])->firstWhere('status', 'held');
        $this->assertSame('held', $held['status']);
        $this->assertSame(4, $held['marked']);
        $this->assertSame(2, $held['present']);
        $this->assertSame(50, $held['percentage']);
    }

    public function test_the_full_roster_page_lists_every_registered_student(): void
    {
        $fixture = $this->workspaceFixture();

        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get(route('lecturer.courses.roster', $fixture['offering']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                ->component('Lecturer/CourseRoster')
                ->where('title', 'Algorithmic Thinking')
                ->where('roster.total', 4)
                ->has('roster.rows', 4)
                ->where('roster.rows.0.matric', 'CRS/002'));

        $this->withSession(['security.mfa_user' => $fixture['stranger']->id])
            ->actingAs($fixture['stranger']->fresh())
            ->get(route('lecturer.courses.roster', $fixture['offering']))
            ->assertForbidden();
    }
}
