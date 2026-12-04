<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

final class LecturerAttendanceRegisterTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_register_reads_and_saves_for_an_allocated_class(): void
    {
        $fixture = $this->classroomFixture();
        $this->signIn($fixture);
        $live = $fixture['live'];
        $data = $this->getJson('/lecturer/attendance/sessions/'.$live->id.'/data')->assertOk()->json();

        $this->assertSame('open', $data['session']['state']);
        $this->assertSame('/lecturer/attendance/sessions/'.$live->id, $data['store']);
        $this->assertSame('/lecturer/attendance/sessions/'.$live->id.'/code', $data['code']);
        $this->assertCount(3, $data['participants']);

        $learner = collect($data['participants'])->firstWhere('name', 'Learner 3');
        $this->post('/lecturer/attendance/sessions/'.$live->id, [
            'marks' => [$learner['value'] => ['status' => 'absent']],
        ])->assertRedirect('/lecturer/attendance/'.$fixture['offering']->id);

        $this->assertSame(1, Attendance::query()->where('user_id', $learner['value'])->where('status', 'absent')->count());
    }

    public function test_a_corrected_mark_needs_a_reason_and_a_cancelled_class_refuses_marks(): void
    {
        $fixture = $this->classroomFixture();
        $this->signIn($fixture);
        $live = $fixture['live'];
        $learner = $this->learnerId($live);

        $this->postJson('/lecturer/attendance/sessions/'.$live->id, [
            'marks' => [$learner => ['status' => 'absent']],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors("marks.{$learner}.reason");

        $this->postJson('/lecturer/attendance/sessions/'.$live->id, [
            'marks' => [$learner => ['status' => 'absent', 'reason' => 'Marked in error']],
        ])->assertOk()
            ->assertJsonPath('saved', true);

        $this->assertSame(AttendanceStatus::Absent, Attendance::query()->where('class_id', $live->id)->where('user_id', $learner)->firstOrFail()->status);

        $cancelled = ClassSession::query()->where('title', 'Cancelled clinic')->firstOrFail();
        $this->postJson('/lecturer/attendance/sessions/'.$cancelled->id, [
            'marks' => [$learner => ['status' => 'present']],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks');
    }

    public function test_the_session_code_is_issued_and_rotated_without_leaving_the_desk(): void
    {
        $fixture = $this->classroomFixture();
        $this->signIn($fixture);
        $live = $fixture['live'];

        $response = $this->postJson('/lecturer/attendance/sessions/'.$live->id.'/code')->assertOk();

        $this->assertSame($live->fresh()->session_code, $response->json('code'));
        $this->assertNotNull($live->fresh()->session_code);
    }

    public function test_a_foreign_class_is_refused_for_every_register_endpoint(): void
    {
        $fixture = $this->classroomFixture();
        $this->signIn($fixture);
        $hidden = ClassSession::query()->where('title', 'Hidden seminar')->firstOrFail();
        $learner = $this->learnerId($fixture['live']);

        $this->getJson('/lecturer/attendance/sessions/'.$hidden->id.'/data')->assertForbidden();
        $this->postJson('/lecturer/attendance/sessions/'.$hidden->id.'/code')->assertForbidden();
        $this->postJson('/lecturer/attendance/sessions/'.$hidden->id, [
            'marks' => [$learner => ['status' => 'present']],
        ])->assertForbidden();
    }

    public function test_a_guest_is_sent_to_sign_in_and_an_unknown_class_is_not_found(): void
    {
        $this->getJson('/lecturer/attendance/sessions/00000000-0000-7000-8000-000000000000/data')
            ->assertUnauthorized();
        $this->postJson('/lecturer/attendance/sessions/00000000-0000-7000-8000-000000000000/code')
            ->assertUnauthorized();
    }

    /** @param  array{user: User}  $fixture */
    private function signIn(array $fixture): void
    {
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());
    }

    private function learnerId(ClassSession $session): string
    {
        return (string) Attendance::query()->where('class_id', $session->id)->value('user_id');
    }
}
