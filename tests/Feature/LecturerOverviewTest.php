<?php

namespace Tests\Feature;

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerOverview;
use Tests\TestCase;

class LecturerOverviewTest extends TestCase
{
    use BuildsLecturerOverview;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/lecturer/overview')->assertRedirect(route('login'));
    }

    public function test_password_sign_in_lands_the_lecturer_on_their_overview(): void
    {
        $fixture = $this->overviewFixture();

        $this->post('/login', ['email' => $fixture['user']->email, 'password' => 'password'])
            ->assertRedirect(route('lecturer.overview'));
    }

    public function test_account_without_lecturer_profile_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get('/lecturer/overview')->assertForbidden();
    }

    public function test_overview_greets_the_signed_in_lecturer_without_prototype_copy(): void
    {
        $fixture = $this->overviewFixture();
        $page = $this->actingAs($fixture['user']->fresh())->get('/lecturer/overview');
        $page->assertOk();
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('Lecturer/Overview'));
        $overview = $page->inertiaProps('overview');
        $copy = $overview['greeting'].' '.$overview['description'];

        $this->assertStringContainsString('Amara Okeke', $overview['greeting']);
        $this->assertStringNotContainsString('Dr. Adeyemi', $copy);
        foreach (['Three courses', 'second marker', 'invigilation'] as $prototype) {
            $this->assertStringNotContainsString($prototype, $copy);
        }

        $this->assertSame('2026/2027: semester 1', $overview['semester']);
        $this->assertCount(4, $overview['tiles']);
        $this->assertSame(
            ['Allocated courses', 'Awaiting marking', 'Live classes this week', 'Mean score'],
            array_column($overview['tiles'], 'label'),
        );
        $this->assertSame(
            [
                'courses' => '/lecturer/courses',
                'calendar' => '/calendar',
            ],
            $overview['links'],
        );
    }

    public function test_overview_lists_only_allocated_courses_and_their_marking_queue(): void
    {
        $fixture = $this->overviewFixture();
        $overview = $this->actingAs($fixture['user']->fresh())->get('/lecturer/overview')->inertiaProps('overview');

        $this->assertSame(['OVW101', 'OVW102'], array_column($overview['courses'], 'code'));
        $this->assertSame(['Online', 'Blended'], array_column($overview['courses'], 'mode'));
        $this->assertSame([3, 2], array_column($overview['courses'], 'enrolled'));
        $this->assertSame([33, 0], array_column($overview['courses'], 'completion'));
        $this->assertSame(['OVW/003', 'OVW/002'], array_column($overview['marking'], 'matric'));
        $this->assertSame(['Halima Sani', 'Femi Adebayo'], array_column($overview['marking'], 'student'));
        $this->assertSame(1, $overview['markingNew']);
        $this->assertSame('students total', $overview['tiles'][0]['figureLabel']);
        $this->assertSame('2', $overview['tiles'][1]['value']);
        $this->assertSame('1 arrived in the last 24 hours', $overview['tiles'][1]['change']);
        $this->assertStringContainsString('2 submissions are waiting for a mark.', $overview['description']);
        foreach ($overview['courses'] as $course) {
            $this->assertSame(route('lecturer.courses.show', $course['id'], false), $course['openHref']);
            $this->assertSame(route('learning.index', $course['id'], false), $course['learningHref']);
            $this->assertSame(route('lecturer.courses.assignments.index', $course['id'], false), $course['assessmentHref']);
        }
        foreach ($overview['marking'] as $row) {
            $this->assertNull($row['markHref']);
            $this->assertTrue($row['late']);
        }
    }

    public function test_overview_schedule_is_limited_to_the_next_seven_days(): void
    {
        $fixture = $this->overviewFixture();
        $overview = $this->actingAs($fixture['user']->fresh())->get('/lecturer/overview')->inertiaProps('overview');

        $this->assertSame(['Recursion clinic', 'Algorithms final'], array_column($overview['upcoming'], 'title'));
        $this->assertStringContainsString('OVW101 · 90 min · 3 enrolled', $overview['upcoming'][0]['meta']);
        $this->assertStringContainsString('OVW101 · 90 min · 3 candidates', $overview['upcoming'][1]['meta']);
        $this->assertNotContains('Out of window', array_column($overview['upcoming'], 'title'));
        $this->assertSame('recording to publish', $overview['tiles'][2]['figureLabel']);
        foreach ($overview['upcoming'] as $item) {
            $this->assertNull($item['href']);
        }
    }

    public function test_overview_performance_uses_the_latest_released_result_per_enrolment(): void
    {
        $fixture = $this->overviewFixture();
        $overview = $this->actingAs($fixture['user']->fresh())->get('/lecturer/overview')->inertiaProps('overview');

        $this->assertSame(['W1', 'W2'], $overview['performance']['series']['labels']);
        $this->assertSame([70, 76.67], $overview['performance']['series']['values']);
        $this->assertSame(
            ['OVW101 · Submission rate', 'OVW102 · Submission rate'],
            array_column($overview['performance']['rates'], 'label'),
        );
        $this->assertSame([100, 0], array_column($overview['performance']['rates'], 'value'));
        $this->assertSame('75.00', $overview['tiles'][3]['value']);
        $this->assertSame([70, 76.67], $overview['tiles'][3]['spark']['values']);
    }

    public function test_overview_is_explicit_when_no_courses_are_allocated(): void
    {
        $user = User::factory()->create(['full_name' => 'Solo Lecturer']);
        Lecturer::factory()->create(['user_id' => $user->id]);

        $overview = $this->actingAs($user)->get('/lecturer/overview')->inertiaProps('overview');

        $this->assertSame(
            'No teaching allocations are recorded for you this semester.',
            $overview['description'],
        );
        $this->assertSame([], $overview['courses']);
        $this->assertNull($overview['semester']);
        $this->assertNull($overview['performance']['series']);
        $this->assertSame([], $overview['performance']['rates']);
        $this->assertNull($overview['tiles'][3]['value']);
        $this->assertSame(0, $overview['markingNew']);
    }
}
