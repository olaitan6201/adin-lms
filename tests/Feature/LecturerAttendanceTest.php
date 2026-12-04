<?php

namespace Tests\Feature;

use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

final class LecturerAttendanceTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_redirected_and_non_lecturers_are_forbidden(): void
    {
        $fixture = $this->classroomFixture();

        $this->get('/lecturer/attendance')->assertRedirect(route('login'));
        $this->get('/lecturer/attendance/'.$fixture['offering']->id)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get('/lecturer/attendance/'.$fixture['offering']->id)
            ->assertForbidden();
    }

    public function test_the_bare_path_is_the_self_open_landing_with_its_picker(): void
    {
        $fixture = $this->classroomFixture();

        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/attendance')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Lecturer/Attendance')
                ->where('desk', null)
                ->where('lookup', '/lecturer/attendance/offerings')
                ->where('workspace', null)
                ->where('template', '/lecturer/attendance/{offering}'));
    }

    public function test_the_desk_lists_only_the_offerings_registers_with_their_marks(): void
    {
        $fixture = $this->classroomFixture();
        $desk = $this->openDesk($fixture);

        $this->assertSame([
            'Foreign archive',
            'Practical briefing: titration',
            'Tutorial: consolidation',
            'Workshop: narrative voice',
        ], array_column($desk['registers'], 'title'));
        $this->assertSame(['ACC302'], array_values(array_unique(array_column($desk['registers'], 'course'))));
        $this->assertSame(['closed', 'closed', 'open', 'scheduled'], array_column($desk['registers'], 'state'));
        $this->assertSame(['Register', 'Register', 'Register', 'Plan'], array_column($desk['registers'], 'action'));
        $this->assertSame(['No marks', 'Manual', 'Manual', 'No marks'], array_column($desk['registers'], 'method'));
        $this->assertSame([0, 1, 2, 0], array_column($desk['registers'], 'present'));
        $this->assertSame([0, 0, 0, 0], array_column($desk['registers'], 'absent'));
        $this->assertSame($fixture['live']->id, $desk['openSessionId']);
        $this->assertSame(
            '/lecturer/attendance/sessions/'.$fixture['live']->id.'/data',
            $desk['registers'][2]['registerUrl'],
        );
        $this->assertSame('/lecturer/attendance/'.$fixture['offering']->id.'/report', $desk['report']);
    }

    public function test_the_distribution_and_history_use_only_recorded_registers(): void
    {
        $fixture = $this->classroomFixture();
        $desk = $this->openDesk($fixture);

        $this->assertSame(2, $desk['sessionCount']);
        $this->assertCount(2, $desk['learners']);
        $this->assertSame([100, 100], array_column($desk['learners'], 'percent'));
        $this->assertSame([2, 1], array_column($desk['learners'], 'counted'));
        $this->assertSame([2, 0, 0, 0], array_column($desk['bands'], 'count'));
        $this->assertSame(0, $desk['below']);
    }

    public function test_a_foreign_offering_and_an_unknown_one_are_refused(): void
    {
        $fixture = $this->classroomFixture();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());

        $foreign = Offering::query()
            ->whereHas('curriculumCourse.course', fn ($course) => $course->where('code', 'ENG210'))
            ->firstOrFail();

        $this->get('/lecturer/attendance/'.$foreign->id)->assertForbidden();
        $this->get('/lecturer/attendance/00000000-0000-7000-8000-000000000000')->assertNotFound();
        $this->get('/lecturer/attendance/'.$foreign->id.'/report')->assertForbidden();
    }

    public function test_the_offering_lookup_is_scoped_to_the_lecturers_allocations(): void
    {
        $fixture = $this->classroomFixture();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());

        $this->get('/lecturer/attendance/offerings?q=ACC302')
            ->assertOk()
            ->assertJsonPath('options.0.value', $fixture['offering']->external_offering_id)
            ->assertJsonPath('options.0.record', $fixture['offering']->id);

        $this->get('/lecturer/attendance/offerings?q=ENG210')->assertOk()->assertJsonCount(0, 'options');
    }

    public function test_the_report_downloads_the_standing_for_the_offering(): void
    {
        $fixture = $this->classroomFixture();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());

        $response = $this->get('/lecturer/attendance/'.$fixture['offering']->id.'/report')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Course,Student,Matric,Present,Absent,Total,Percentage,Standing', $csv);
        $this->assertStringContainsString('ACC302', $csv);
        $this->assertStringContainsString('Learner 1', $csv);
        $this->assertStringContainsString('100%', $csv);
        $this->assertStringContainsString('Good', $csv);
    }

    /** @param  array{user: User, offering: Offering}  $fixture */
    private function openDesk(array $fixture): array
    {
        $page = $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/attendance/'.$fixture['offering']->id);
        $page->assertOk();
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->component('Lecturer/Attendance')
            ->where('workspace', '/lecturer/courses/'.$fixture['offering']->id));

        return $page->inertiaProps('desk');
    }
}
