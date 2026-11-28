<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class StaffReferenceLookupTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_lecturer_lookup_requires_staff_management_and_returns_named_rows(): void
    {
        $department = Department::factory()->create(['code' => 'CSC', 'name' => 'Computer Science']);
        $account = User::factory()->create(['full_name' => 'Grace Hopper']);
        Lecturer::factory()->create([
            'user_id' => $account->id,
            'department_id' => $department->id,
            'staff_number' => 'STF-100',
        ]);
        $this->actingAs(User::factory()->create())
            ->getJson(route('staff.lecturers', ['q' => 'Grace']))
            ->assertForbidden();
        $this->academicUser();
        $response = $this->getJson(route('staff.lecturers', ['q' => 'Grace']));
        $response->assertOk()
            ->assertJsonPath('options.0.value', 'STF-100')
            ->assertJsonPath('options.0.label', 'Grace Hopper')
            ->assertJsonPath('options.0.description', 'STF-100 · Computer Science');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->getJson(route('staff.lecturers', ['q' => 'STF-1']))
            ->assertOk()->assertJsonPath('options.0.value', 'STF-100');
        $this->getJson(route('staff.lecturers', ['q' => 'G']))
            ->assertOk()->assertExactJson(['options' => []]);
    }

    public function test_guardian_sharing_lookup_requires_grant_management(): void
    {
        $student = Student::factory()->create([
            'user_id' => null,
            'external_student_id' => 'STU-GUARD-1',
            'matric_number' => 'DEMO/777',
            'source_name' => 'Ada Lovelace',
        ]);
        $this->academicUser('institutional_admin');
        $this->getJson(route('guardian.permissions.student-options', ['q' => 'Lovelace']))
            ->assertForbidden();
        $this->academicUser('super_admin');
        $this->getJson(route('guardian.permissions.student-options', ['q' => 'Lovelace']))
            ->assertOk()
            ->assertJsonPath('options.0.value', $student->external_student_id)
            ->assertJsonPath('options.0.label', 'Ada Lovelace')
            ->assertJsonPath('options.0.description', 'DEMO/777');
    }
}
