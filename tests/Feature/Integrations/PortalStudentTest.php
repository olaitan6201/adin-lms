<?php

namespace Tests\Feature\Integrations;

use App\Enums\StudentStatus;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\Integrations\PortalStudent;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PortalStudentTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = Student::factory()->create();
        $this->configurePortal($this->student);
    }

    public function test_only_the_confirmed_pair_resolves_without_writing_a_link(): void
    {
        $before = $this->student->fresh()->getAttributes();
        $account = app(PortalStudent::class)->resolve(self::ISSUER, self::SUBJECT);
        $this->assertTrue($account->is($this->student->user));
        $this->assertDenied(self::ISSUER, $account->email);
        $this->assertDenied('https://other.example.test', self::SUBJECT);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('students', 1);
        $this->assertSame($before, $this->student->fresh()->getAttributes());
    }

    public function test_duplicate_subject_and_reverse_mapping_conflicts_are_rejected(): void
    {
        $row = config('student-sso.mappings.0');
        foreach ([$row, ['subject' => 'second', 'student_code' => 'other'] + $row,
            ['subject' => 'third', 'user_id' => fake()->uuid()] + $row] as $duplicate) {
            config(['student-sso.mappings' => [$row, $duplicate]]);
            $this->assertDenied();
        }
    }

    public function test_an_unlinked_or_reassigned_student_cannot_sign_in(): void
    {
        $this->student->forceFill(['user_id' => null])->save();
        $this->assertDenied();
        $this->assertNull($this->student->fresh()->user_id);
        $other = User::factory()->create();
        $this->student->forceFill(['user_id' => $other->id])->save();
        $this->assertDenied();
        $this->assertSame($other->id, $this->student->fresh()->user_id);
    }

    public function test_inactive_profiles_accounts_and_lecturers_are_not_permitted(): void
    {
        $this->student->forceFill(['status' => StudentStatus::Suspended])->save();
        $this->assertDenied();
        $this->student->forceFill(['status' => StudentStatus::Active])->save();
        $this->student->user->forceFill(['status' => 'disabled'])->save();
        $this->assertDenied();
        $this->student->user->forceFill(['status' => 'active'])->save();
        Lecturer::factory()->create(['user_id' => $this->student->user_id]);
        $this->assertDenied();
    }

    public function test_non_student_role_grant_excludes_the_account(): void
    {
        $this->seed(AuthoritySeeder::class);
        $this->artisan('authority:grant', [
            'user' => $this->student->user_id, 'role' => 'institutional_admin', 'scope' => 'institution',
        ])->assertSuccessful();
        $this->assertDenied();
    }

    private function assertDenied(string $issuer = self::ISSUER, string $subject = self::SUBJECT): void
    {
        try {
            app(PortalStudent::class)->resolve($issuer, $subject);
            $this->fail('Expected a rejected identity.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
