<?php

namespace Tests\Feature\Integrations;

use App\Models\AuthSession;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\GradingPolicy;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

final class PortalHistoryTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    public function test_cutover_and_explicit_rollback_preserve_student_history_without_reopening_a_withdrawn_course(): void
    {
        $student = Student::factory()->create();
        $user = $student->user;
        $entry = Enrolment::factory()->withdrawn()->create(['student_id' => $student->id]);
        $active = Enrolment::factory()->create(['student_id' => $student->id]);
        $module = Module::factory()->create(['offering_id' => $entry->offering_id]);
        $progress = LessonProgress::forceCreate([
            'module_id' => $module->id, 'enrolment_id' => $entry->id,
            'last_seen' => now()->subDays(4), 'completed_at' => now()->subDays(4),
        ]);
        $grade = $this->releasedResult($entry);
        $records = collect([$student, $entry, $active, $progress, $grade]);
        $before = $records->map(fn ($record) => $record->fresh()->getAttributes())->all();
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $this->post('/login', $credentials)->assertRedirectToRoute('student.overview');
        $this->artisan('security:revoke-sessions', ['user' => $user->id])->assertSuccessful();
        $this->assertNotNull(AuthSession::sole()->revoked_at);

        $this->configurePortal($student);
        config(['student-sso.cutover_user_ids' => [$user->id]]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->get($this->callbackUrl())->assertRedirectToRoute('student.overview');
        $this->assertAuthenticatedAs($user);
        $this->get(route('students.history', $student))->assertInertia(fn (Page $page) => $page
            ->where('records', fn ($records) => collect($records)->contains(
                fn ($row) => $row['status'] === 'withdrawn' && $row['result']['grade'] === 'A',
            )));
        $this->get(route('student.courses.play', $entry->offering_id))->assertNotFound();
        $this->assertSame($before, $records->map(fn ($record) => $record->fresh()->getAttributes())->all());

        config(['student-sso.enabled' => false]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->assertSame(0, AuthSession::whereNull('revoked_at')->count());
        config(['student-sso.cutover_user_ids' => []]);
        $this->post('/login', $credentials)->assertRedirectToRoute('student.overview');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->password_hash, $user->fresh()->password_hash);
        $this->assertSame($before, $records->map(fn ($record) => $record->fresh()->getAttributes())->all());
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('enrolments', 2);
    }

    private function releasedResult(Enrolment $entry): Grade
    {
        $policy = GradingPolicy::forceCreate(['name' => 'Demo', 'version' => 1, 'rounding_rule' => 'half_up']);

        return Grade::forceCreate([
            'enrolment_id' => $entry->id, 'policy_id' => $policy->id, 'total_percent' => 71,
            'revision' => 1, 'grade' => 'A', 'approved_by' => User::factory()->create()->id,
            'moderation_status' => 'approved', 'approved_at' => now()->subDay(), 'published_at' => now()->subHour(),
        ]);
    }
}
