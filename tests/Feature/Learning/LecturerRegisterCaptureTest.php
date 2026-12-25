<?php

namespace Tests\Feature\Learning;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Lecturer;
use App\Models\User;

/**
 * LMS-12-01's lecturer half: the person who teaches the class captures presence on the register they
 * sign in to, and every readback separates that staff mark from the learner measures behind it.
 */
class LecturerRegisterCaptureTest extends LearningTestCase
{
    public function test_the_lecturer_captures_their_own_presence_and_reads_it_back_as_staff(): void
    {
        $class = $this->schedule('Lecturer captures the register');
        $marks = ['marks' => [
            $this->learner->id => ['status' => 'present'],
            $this->teacher->id => ['status' => 'present'],
        ]];

        $this->asLecturer()->postJson($this->store($class), $marks)
            ->assertOk()
            ->assertJsonPath('saved', true);

        $register = $this->asLecturer()->getJson($this->data($class))->assertOk()->json();
        $own = collect($register['staff'])->firstWhere('value', $this->teacher->id);

        $this->assertNotContains($this->teacher->id, array_column($register['participants'], 'value'));
        $this->assertSame([$this->teacher->id], array_column($register['staff'], 'value'));
        $this->assertSame('present', $own['mark']);
        $this->assertSame(1, $register['session']['present'], 'The lecturer mark joined the learner tally.');
        $this->assertSame(2, Attendance::query()->where('class_id', $class->id)->count());

        $this->asLecturer()->postJson($this->store($class), $marks)->assertOk();
        $this->assertDatabaseCount('attendance', 2);
        $this->assertSame(
            1,
            Attendance::query()->where('class_id', $class->id)->where('user_id', $this->teacher->id)->count(),
        );

        $first = Attendance::query()->where('user_id', $this->teacher->id)->sole();
        $this->assertSame($this->teacher->id, $first->recorded_by);
        $this->asLecturer()->postJson($this->store($class), [
            'marks' => [$this->teacher->id => ['status' => 'absent']],
        ])->assertUnprocessable()->assertJsonValidationErrors("marks.{$this->teacher->id}.reason");

        $this->travel(25)->minutes();
        $reason = 'Called away to a departmental meeting';
        $this->asLecturer()->postJson($this->store($class), [
            'marks' => [$this->teacher->id => ['status' => 'absent', 'reason' => $reason]],
        ])->assertOk();

        $corrected = Attendance::query()->where('user_id', $this->teacher->id)->sole();
        $this->assertTrue($corrected->recorded_at->gt($first->recorded_at));
        $audit = AuditLog::query()->whereAction('attendance.recorded')
            ->where('subject_key', AuditLog::subject($corrected))
            ->latest('id')->firstOrFail();
        $this->assertSame($reason, $audit->details['reason']);
        $this->assertSame($this->teacher->id, $audit->actor_id);
        $this->assertSame('present', $audit->details['before']);
        $this->assertSame('absent', $audit->details['after']);
        $this->assertNotNull($audit->occurred_at);

        $export = $this->asLecturer()
            ->get($this->base.'/classes/'.$class->id.'/register')
            ->assertDownload()
            ->streamedContent();
        $this->assertStringContainsString($this->teacher->id.',absent,manual,staff,', $export);
        $this->assertStringContainsString($this->learner->id.',present,manual,learner,', $export);
    }

    public function test_the_desk_counts_the_lecturers_own_mark_out_of_every_learner_figure(): void
    {
        $class = $this->schedule('Lecturer counts beside the cohort');
        $this->asLecturer()->postJson($this->store($class), [
            'marks' => [$this->teacher->id => ['status' => 'present']],
        ])->assertOk();

        $desk = $this->asLecturer()->get(route('lecturer.attendance.show', $this->offering))
            ->assertOk()
            ->inertiaProps('desk');
        $row = collect($desk['registers'])->firstWhere('title', $class->title);

        $this->assertNotNull($row, 'The captured class left the desk.');
        $this->assertSame(0, $row['present'], 'The lecturer mark was counted as a learner present.');
        $this->assertSame('No marks', $row['method'], 'The desk read the lecturer mark as a learner mark.');

        $this->actingAs($this->learner)
            ->get($this->base.'/classes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('percentage', null));
    }

    public function test_the_online_session_bridge_captures_a_lecturer_once_and_stays_staff(): void
    {
        $class = $this->schedule('Online session bridge capture');
        $path = route('learning.provider', [$this->offering, $class], false);
        $key = str_repeat('b', 32);
        $stamp = (string) now()->timestamp;
        $payload = ['staff_number' => $this->teacher->lecturer->staff_number];
        config(['learning.attendance_bridge_key' => $key]);
        $signature = hash_hmac(
            'sha256',
            implode("\n", [$stamp, 'POST', $path, json_encode($payload)]),
            $key,
        );
        $headers = ['X-Learning-Timestamp' => $stamp, 'X-Learning-Signature' => $signature];

        $this->postJson($path, $payload, $headers)->assertNoContent();
        $this->postJson($path, $payload, $headers)->assertNoContent();

        $mark = Attendance::query()->where('class_id', $class->id)->sole();
        $this->assertSame($this->teacher->id, $mark->user_id);
        $this->assertSame('provider', $mark->method->value);
        $this->assertNull($mark->recorded_by);

        $register = $this->asLecturer()->getJson($this->data($class))->assertOk()->json();

        $this->assertSame([$this->teacher->id], array_column($register['staff'], 'value'));
        $this->assertSame('present', collect($register['staff'])->firstOrFail()['mark']);
        $this->assertSame(0, $register['session']['present']);
        $this->assertSame(0, count(array_intersect(
            [$this->teacher->id],
            array_column($register['participants'], 'value'),
        )));
    }

    public function test_the_register_door_refuses_everyone_outside_the_offering(): void
    {
        $class = $this->schedule('Register behind a locked door');
        $marks = ['marks' => [$this->learner->id => ['status' => 'present']]];
        $stranger = User::factory()->create();
        $rival = User::factory()->create(['full_name' => 'Rival Lecturer']);
        Lecturer::factory()->create(['user_id' => $rival->id]);

        $this->actingAs($stranger)->postJson($this->store($class), $marks)->assertForbidden();
        $this->actingAs($stranger)->getJson($this->data($class))->assertForbidden();
        $this->actingAs($rival)->postJson($this->store($class), $marks)->assertForbidden();
        $this->actingAs($rival)->getJson($this->data($class))->assertForbidden();
        $this->assertDatabaseCount('attendance', 0);
    }

    private function asLecturer(): static
    {
        return $this->withSession(['security.mfa_user' => $this->teacher->id])->actingAs($this->teacher);
    }

    private function store(ClassSession $class): string
    {
        return route('lecturer.attendance.register.store', ['session' => $class->id], absolute: false);
    }

    private function data(ClassSession $class): string
    {
        return route('lecturer.attendance.register.data', ['session' => $class->id], absolute: false);
    }
}
