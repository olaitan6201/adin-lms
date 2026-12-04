<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerCourses;
use Tests\TestCase;

class LecturerCoursesTest extends TestCase
{
    use BuildsLecturerCourses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function open(User $user): array
    {
        $page = $this->withSession(['security.mfa_user' => $user->id])
            ->actingAs($user->fresh())
            ->get('/lecturer/courses');
        $page->assertOk();
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia->component('Lecturer/Courses'));

        return $page->inertiaProps('courses');
    }

    public function test_guests_are_redirected_and_non_lecturers_are_forbidden(): void
    {
        $this->get('/lecturer/courses')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/lecturer/courses')->assertForbidden();
    }

    public function test_page_matches_the_frozen_contract_for_the_signed_in_lecturer(): void
    {
        $fixture = $this->coursesFixture();
        $data = $this->open($fixture['user']);

        $this->assertSame([
            'description', 'semester', 'links', 'routes', 'counts', 'courseBadge', 'studentBadge',
            'progressBasis', 'courses', 'workload', 'preparation', 'preparationOverflow', 'students',
        ], array_keys($data));
        $this->assertSame(['workload' => route('workload.index', [], false)], $data['links']);
        $this->assertSame([
            'request' => route('lecturer.allocations.store', [], false),
            'offerings' => route('lecturer.allocations.offerings', [], false),
        ], $data['routes']);
        $this->assertSame(['courses' => 4, 'students' => 7], $data['counts']);
        $this->assertSame('4 courses', $data['courseBadge']);
        $this->assertSame('7 students', $data['studentBadge']);
        $this->assertSame(
            'Courses allocated to you this semester. Only allocations made to you by your institution appear here.',
            $data['description'],
        );
        $this->assertSame(
            'Learner progress is the share of registered students marked complete for the course.',
            $data['progressBasis'],
        );
        $this->assertSame('2026/2027: semester 1', $data['semester']);
        $this->assertSame(['CRS101', 'CRS102', 'CRS103', 'CRS104'], array_column($data['courses'], 'code'));
        $this->assertSame([
            'id', 'code', 'title', 'term', 'mode', 'enrolled', 'completion', 'openHref', 'state', 'stateLabel',
            'classroomHref', 'assignmentsHref',
        ], array_keys($data['courses'][0]));
        $this->assertSame(['Online', 'Blended', 'Face to face', 'Online'], array_column($data['courses'], 'mode'));
        $this->assertSame(['Published', 'Draft', 'Unpublished', 'Archived'], array_column($data['courses'], 'stateLabel'));
        $this->assertSame(['published', 'draft', 'unpublished', 'archived'], array_column($data['courses'], 'state'));
        $this->assertSame([4, 2, 1, 0], array_column($data['courses'], 'enrolled'));
        $this->assertSame([25, 0, 0, null], array_column($data['courses'], 'completion'));
        $this->assertSame('Algorithmic Thinking', $data['courses'][0]['title']);
        $this->assertSame('2026/2027 · Semester 1', $data['courses'][0]['term']);
        foreach ($data['courses'] as $course) {
            $this->assertSame(route('lecturer.courses.show', $course['id'], false), $course['openHref']);
            $this->assertSame(route('lecturer.classroom', $course['id'], false), $course['classroomHref']);
            $this->assertSame(
                route('lecturer.courses.assignments.index', $course['id'], false),
                $course['assignmentsHref'],
            );
        }
    }

    public function test_a_second_lecturer_sees_only_their_own_allocations(): void
    {
        $fixture = $this->coursesFixture();
        $data = $this->open($fixture['stranger']);

        $this->assertSame(['CRS900'], array_column($data['courses'], 'code'));
        $this->assertSame(['courses' => 1, 'students' => 1], $data['counts']);
        $this->assertSame('1 course', $data['courseBadge']);
        $this->assertSame('1 student', $data['studentBadge']);
    }

    public function test_workload_counts_contact_hours_scripts_sittings_and_students(): void
    {
        $fixture = $this->coursesFixture();
        $workload = $this->open($fixture['user'])['workload'];

        $this->assertSame(
            ['Scheduled classes', 'Scripts to mark', 'Examination sittings', 'Students supervised'],
            array_column($workload, 'label'),
        );
        $this->assertSame(['5 hours', '2 scripts', '1', '7'], array_column($workload, 'value'));
    }

    public function test_preparation_lists_latest_plan_revisions_and_the_newest_five_recordings(): void
    {
        $fixture = $this->coursesFixture();
        $data = $this->open($fixture['user']);
        $items = $data['preparation'];

        $this->assertCount(7, $items);
        $this->assertSame('CRS101 teaching plan', $items[0]['label']);
        $this->assertSame(['value' => 'submitted', 'label' => 'Submitted'], $items[0]['state']);
        $this->assertSame('amber', $items[0]['tone']);
        $this->assertSame('CRS102 teaching plan', $items[1]['label']);
        $this->assertSame(['value' => 'approved', 'label' => 'Approved'], $items[1]['state']);
        $this->assertSame('emerald', $items[1]['tone']);
        $recordings = array_slice($items, 2);
        $this->assertSame(array_slice($fixture['recordingLabels'], 0, 5), array_column($recordings, 'label'));
        $this->assertSame(['value' => 'pending', 'label' => 'Pending'], $recordings[0]['state']);
        $this->assertSame('amber', $recordings[0]['tone']);
        $this->assertSame(2, $data['preparationOverflow']);
    }

    public function test_student_bands_use_the_registered_cohort_and_released_results(): void
    {
        $fixture = $this->coursesFixture();
        $students = $this->open($fixture['user'])['students'];

        $this->assertSame(7, $students['total']);
        $this->assertSame(1, $students['unbanded']);
        $this->assertSame('Where your students stand on released results', $students['subtitle']);
        $this->assertSame(
            "Bands use each registered student's latest approved result published to students. 1 of 7 have no released result yet.",
            $students['basis'],
        );
        $this->assertSame([
            ['strong', 'Strong (80%+)', 2, '#10B981'],
            ['steady', 'Steady (60-79%)', 1, '#3B82F6'],
            ['borderline', 'Borderline (50-59%)', 2, '#F59E0B'],
            ['risk', 'At risk (<50%)', 1, '#F43F5E'],
        ], array_map(fn (array $band): array => array_values($band), $students['bands']));
    }

    public function test_lecturer_without_allocations_gets_the_named_empty_state(): void
    {
        $fixture = $this->emptyCoursesFixture();
        $data = $this->open($fixture['user']);

        $this->assertSame('No courses are allocated to you this semester.', $data['description']);
        $this->assertSame([], $data['courses']);
        $this->assertSame(['courses' => 0, 'students' => 0], $data['counts']);
        $this->assertSame('', $data['courseBadge']);
        $this->assertSame('', $data['studentBadge']);
        $this->assertNull($data['semester']);
        $this->assertSame([], $data['workload']);
        $this->assertSame([], $data['preparation']);
        $this->assertSame(0, $data['preparationOverflow']);
        $this->assertNull($data['students']);
    }

    public function test_measured_zeros_are_shown_and_an_empty_cohort_suppresses_students(): void
    {
        $fixture = $this->unmeasuredCoursesFixture();
        $data = $this->open($fixture['user']);

        $this->assertSame('1 course', $data['courseBadge']);
        $this->assertSame('', $data['studentBadge']);
        $this->assertSame(['0 hours', '0 scripts', '0', '0'], array_column($data['workload'], 'value'));
        $this->assertSame([], $data['preparation']);
        $this->assertNull($data['students']);
        $this->assertSame([null], array_column($data['courses'], 'completion'));
        $this->assertSame(['Draft'], array_column($data['courses'], 'stateLabel'));
    }
}
