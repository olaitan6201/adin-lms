<?php

namespace Tests\Feature\Learning;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\LearningEvent;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Page;

class StudentCheckInTest extends LearningTestCase
{
    private const CODE = 'DEMOCSC101-ABC123';

    private const REFUSED = 'That code does not open one of your classes right now. Check it with your lecturer.';

    public function test_a_learner_typing_the_live_code_is_marked_present_and_the_write_is_attributed(): void
    {
        $class = $this->open('Week 5 seminar');
        $this->actingAs($this->learner)->get('/student/check-in')->assertInertia(fn (Page $page) => $page
            ->component('Learning/CheckIn')
            ->where('store', '/student/check-in')
            ->where('open.0.title', 'Week 5 seminar')
            ->where('open.0.marked', null)
            ->whereNull('flash')
            ->missing('open.0.session_code'));

        $this->post('/student/check-in', ['code' => self::CODE])
            ->assertRedirect('/student/check-in')
            ->assertSessionHasNoErrors()
            ->assertSessionHas(
                'status',
                fn (string $receipt) => preg_match(
                    '/^You are marked present for Week 5 seminar, which started at \d{2}:\d{2}\.$/',
                    $receipt,
                ) === 1,
            );

        $mark = Attendance::where('class_id', $class->id)->where('user_id', $this->learner->id)->sole();
        $this->assertSame(AttendanceStatus::Present, $mark->status);
        $this->assertSame(AttendanceMethod::CheckIn, $mark->method);
        $this->assertSame($this->learner->id, (string) $mark->recorded_by);

        $audit = AuditLog::where('subject_key', 'attendance:'.$mark->id)->sole();
        $this->assertSame(LearningEvent::AttendanceRecorded->value, $audit->action);
        $this->assertSame($this->learner->id, (string) $audit->actor_id);
        // jsonb does not preserve key order, so the receipt is read one field at a time.
        $this->assertNull($audit->details['before']);
        $this->assertSame('present', $audit->details['after']);
        $this->assertNull($audit->details['reason']);
        $this->assertSame('check_in', $audit->details['method']);
    }

    public function test_a_learner_only_sees_the_classes_of_theirs_that_are_running_now(): void
    {
        $this->open('Yesterday', startsBefore: CarbonImmutable::now()->subDays(2), endsBefore: CarbonImmutable::now()->subHour());
        $this->open('Tomorrow', startsBefore: CarbonImmutable::now()->addDay(), endsBefore: CarbonImmutable::now()->addDays(2));
        $this->open('Cancelled', status: ClassStatus::Cancelled);
        $this->open('No code issued', code: null);
        $this->open('Mine is running');

        $this->actingAs($this->learner)->get('/student/check-in')->assertInertia(
            fn (Page $page) => $page->has('open', 1)->where('open.0.title', 'Mine is running'),
        );
    }

    public function test_a_code_from_another_class_is_refused_exactly_like_a_wrong_one(): void
    {
        $notMine = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->sole();
        $elsewhere = $this->open('A class I am not in', offering: $notMine, code: 'DEMOCSC101-ZZZ999');
        $mine = $this->open('A live class of mine');
        $this->actingAs($this->learner);

        foreach (['DEMOCSC101-ZZZ999', 'DEMOCSC101-NOPE12', 'democsc101-abc999'] as $guess) {
            $this->post('/student/check-in', ['code' => $guess])->assertSessionHasErrors('code', self::REFUSED);
        }

        $this->assertSame(0, Attendance::where('class_id', $elsewhere->id)->count());
        $this->assertSame(0, Attendance::where('class_id', $mine->id)->count());
        $this->assertSame(0, Attendance::where('user_id', $this->learner->id)->count());
    }

    public function test_a_code_is_typed_as_read_out_and_a_class_only_opens_while_it_runs(): void
    {
        $example = 'Enter the session code as read out, for example CSC101-A1B2C3.';
        $this->open('Just finished', endsBefore: CarbonImmutable::now()->subMinute());
        $this->actingAs($this->learner);

        $this->post('/student/check-in', [])->assertSessionHasErrors('code', 'The code field is required.');
        $this->post('/student/check-in', ['code' => 'CSC101'])->assertSessionHasErrors('code', $example);
        $this->post('/student/check-in', ['code' => str_repeat('A', 25)])
            ->assertSessionHasErrors('code', 'The code must not be greater than 24 characters.');
        $this->post('/student/check-in', ['code' => self::CODE])->assertSessionHasErrors('code', self::REFUSED);
        $this->assertSame(0, Attendance::count());
    }

    public function test_a_check_in_cannot_overwrite_a_mark_the_staff_made(): void
    {
        $class = $this->open('Week 5 seminar');
        $this->actingAs($this->teacher)->post($this->base.'/classes/'.$class->id.'/marks', [
            'user_id' => $this->learner->id,
            'status' => 'absent',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->learner);

        $this->post('/student/check-in', ['code' => self::CODE])->assertSessionHasErrors(
            'code',
            'You are already marked absent for this class. Ask your lecturer to correct it.',
        );

        $mark = Attendance::where('class_id', $class->id)->sole();
        $this->assertSame(AttendanceStatus::Absent, $mark->status);
        $this->assertSame(AttendanceMethod::Manual, $mark->method);
        $this->assertSame($this->teacher->id, (string) $mark->recorded_by);
        $this->assertSame(1, AuditLog::where('subject_key', 'attendance:'.$mark->id)->count());
    }

    public function test_a_replayed_check_in_leaves_one_mark_and_points_at_the_lecturer(): void
    {
        $class = $this->open('Week 5 seminar');
        $this->actingAs($this->learner);
        $this->post('/student/check-in', ['code' => self::CODE])->assertSessionHasNoErrors();

        $this->post('/student/check-in', ['code' => self::CODE])->assertSessionHasErrors(
            'code',
            'You are already marked present for this class. Ask your lecturer to correct it.',
        );
        $this->assertSame(1, Attendance::where('class_id', $class->id)->count());
        $this->assertSame(1, Attendance::where('user_id', $this->learner->id)->count());
    }

    public function test_the_desk_belongs_to_learners_and_a_withdrawn_enrolment_opens_nothing(): void
    {
        $this->open('Week 5 seminar');
        $this->actingAs($this->teacher)->get('/student/check-in')->assertForbidden();
        $this->post('/student/check-in', ['code' => self::CODE])->assertForbidden();

        $this->actingAs($this->learner)->withdraw();
        $this->get('/student/check-in')->assertInertia(fn (Page $page) => $page->has('open', 0));
        $this->post('/student/check-in', ['code' => self::CODE])->assertSessionHasErrors('code', self::REFUSED);
        $this->assertSame(0, Attendance::count());
    }

    public function test_the_redemption_is_rate_limited_before_it_can_walk_the_code_space(): void
    {
        $this->open('Week 5 seminar');
        $this->actingAs($this->learner);
        foreach (range(1, 10) as $ignored) {
            $this->post('/student/check-in', ['code' => 'DEMOCSC101-NOPE12'])->assertSessionHasErrors('code');
        }

        $this->post('/student/check-in', ['code' => self::CODE])->assertStatus(429);
        $this->assertSame(0, Attendance::count());
    }

    private function open(
        string $title,
        ClassStatus $status = ClassStatus::Scheduled,
        ?string $code = self::CODE,
        ?Offering $offering = null,
        ?CarbonImmutable $startsBefore = null,
        ?CarbonImmutable $endsBefore = null,
    ): ClassSession {
        $starts = $startsBefore ?? CarbonImmutable::now()->subMinutes(20);

        return ClassSession::forceCreate([
            'offering_id' => ($offering ?? $this->offering)->id,
            'title' => $title,
            'status' => $status,
            'starts_at' => $starts,
            'ends_at' => $endsBefore ?? $starts->copy()->addHour(),
            'session_code' => $code,
        ]);
    }
}
