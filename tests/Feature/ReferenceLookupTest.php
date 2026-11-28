<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

class ReferenceLookupTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_offering_lookup_requires_staff_management_and_matches_the_course(): void
    {
        $offering = $this->offering('OFF-100', 'CSC101', 'Intro to Computing');
        $faculty = Faculty::factory()->create(['code' => 'SCI', 'name' => 'Faculty of Science']);
        $department = Department::factory()->create([
            'faculty_id' => $faculty->id,
            'code' => 'CSC',
            'name' => 'Computer Science',
        ]);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->getJson(route('staff.offerings', ['q' => 'CSC101']))
            ->assertForbidden();
        $this->actingAs($outsider)->getJson(route('staff.departments', ['q' => 'Computer']))->assertForbidden();
        $this->academicUser();
        $this->getJson(route('staff.offerings', ['q' => 'CSC101']))->assertOk()
            ->assertJsonPath('options.0.value', $offering->external_offering_id)
            ->assertJsonPath('options.0.label', 'CSC101 · Intro to Computing')
            ->assertJsonPath('options.0.description', '2024/2025 · Semester 1 · Section A');
        $response = $this->getJson(route('staff.departments', ['q' => 'Computer']));
        $response->assertOk()
            ->assertJsonPath('options.0.value', $department->id)
            ->assertJsonPath('options.0.description', 'CSC · Faculty of Science');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->getJson(route('staff.offerings', ['q' => 'C']))->assertOk()->assertExactJson(['options' => []]);
    }

    public function test_grant_references_require_grant_management_and_echo_names(): void
    {
        $target = User::factory()->create();
        $faculty = Faculty::factory()->create(['code' => 'SCI', 'name' => 'Faculty of Science']);
        $department = Department::factory()->create([
            'faculty_id' => $faculty->id,
            'code' => 'CSC',
            'name' => 'Computer Science',
        ]);
        $this->academicUser();
        $this->references($target, 'department', 'Computer')->assertForbidden();
        $this->academicUser('super_admin');
        $this->references($target, 'department', 'Computer')
            ->assertOk()
            ->assertJsonPath('options.0.value', $department->code)
            ->assertJsonPath('options.0.label', $department->name)
            ->assertJsonPath('options.0.description', 'CSC · Faculty of Science');
        $this->references($target, 'faculty', 'Science')
            ->assertOk()
            ->assertJsonPath('options.0.value', $faculty->code);
        $offering = $this->offering('OFF-200', 'CSC201', 'Data Structures');
        $this->references($target, 'offering', 'Data')
            ->assertOk()
            ->assertJsonPath('options.0.value', $offering->external_offering_id)
            ->assertJsonPath('options.0.label', 'CSC201 · Data Structures');
    }

    public function test_student_lookup_requires_link_permissions_and_returns_contact_identity(): void
    {
        $student = Student::factory()->create([
            'user_id' => null,
            'external_student_id' => 'STU-LOOKUP-1',
            'matric_number' => 'DEMO/001',
            'source_name' => 'Ada Lovelace',
        ]);
        $this->academicUser();
        $response = $this->getJson(route('students.link.options', ['q' => 'Lovelace']));
        $response->assertOk()
            ->assertJsonPath('options.0.value', $student->external_student_id)
            ->assertJsonPath('options.0.label', 'Ada Lovelace')
            ->assertJsonPath('options.0.description', 'DEMO/001');
        $this->actingAs(User::factory()->create())
            ->getJson(route('students.link.options', ['q' => 'Lovelace']))
            ->assertForbidden();
    }

    public function test_grant_lookup_refuses_self_and_unknown_kinds(): void
    {
        $admin = $this->academicUser('super_admin');
        $this->references($admin, 'faculty', 'Science')->assertForbidden();
        $target = User::factory()->create();
        $this->references($target, 'programme', 'Science')->assertNotFound();
        $this->references($target, 'faculty', str_repeat('a', 192))->assertUnprocessable();
    }

    public function test_lookup_wildcards_are_literal_and_results_are_capped(): void
    {
        $this->offering('OFF_100', 'CSC101', 'Intro to Computing');
        $this->academicUser();
        $this->getJson(route('staff.offerings', ['q' => '%%']))
            ->assertOk()
            ->assertExactJson(['options' => []]);
        $this->getJson(route('staff.offerings', ['q' => 'OFF_1']))
            ->assertOk()
            ->assertJsonPath('options.0.value', 'OFF_100');
        foreach (range(1, 25) as $number) {
            Student::factory()->create([
                'user_id' => null,
                'external_student_id' => "STU-CAP-{$number}",
                'source_name' => "Cap Student {$number}",
            ]);
        }
        $response = $this->getJson(route('students.link.options', ['q' => 'Cap Student']));
        $response->assertOk()->assertJsonCount(20, 'options');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    private function references(User $account, string $kind, string $query): TestResponse
    {
        return $this->getJson(route('accounts.access.references', [
            'account' => $account->id,
            'kind' => $kind,
            'q' => $query,
        ]));
    }

    private function offering(string $reference, string $code, string $title): Offering
    {
        $session = AcademicSession::factory()->create(['label' => '2024/2025']);
        $semester = Semester::factory()->create(['session_id' => $session->id, 'position' => 1]);
        $course = Course::factory()->create(['code' => $code]);
        $curriculum = CurriculumCourse::factory()->create(['course_id' => $course->id, 'title' => $title]);

        return Offering::factory()->create([
            'external_offering_id' => $reference,
            'curriculum_course_id' => $curriculum->id,
            'semester_id' => $semester->id,
            'section' => 'A',
        ]);
    }
}
