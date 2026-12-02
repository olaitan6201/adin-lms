<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Programme;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class PeopleDeskStudentsTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_student_tab_reports_feed_stats_and_attendance_standings(): void
    {
        $this->academicUser();
        $officer = User::factory()->create();
        $offering = Offering::factory()->create();
        $alerted = Student::factory()->create();
        $present = Student::factory()->create();
        Student::factory()->create(['user_id' => null]);
        foreach (range(1, 3) as $day) {
            $class = $this->lesson($offering, $day);
            $this->mark($class, $officer, $alerted, $day === 1 ? AttendanceStatus::Present : AttendanceStatus::Absent);
            $this->mark($class, $officer, $present, AttendanceStatus::Present);
        }
        AuditLog::forceCreate([
            'action' => 'feed.reconciled',
            'subject_key' => 'feed:registrations',
            'details' => ['count' => 142],
            'occurred_at' => CarbonImmutable::now()->subHours(2),
        ]);

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student_stats.import.when', CarbonImmutable::now()->subHours(2)->format('j M Y, H:i'))
                ->where('student_stats.import.detail', '142 registration changes applied.')
                ->where('student_stats.unlinked', 1)
                ->where('student_stats.alerts', 1)
                ->where('student_records', fn (iterable $records): bool => collect($records)
                    ->pluck('attendance')
                    ->filter(fn (mixed $value): bool => $value !== null)
                    ->sort()
                    ->values()
                    ->all() === [33, 100]));
    }

    public function test_student_records_paginate_beyond_the_first_page(): void
    {
        $this->academicUser();
        Student::factory()->count(26)->create();

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student_records', fn (iterable $records): bool => collect($records)->count() === 25)
                ->where('student_pagination.previous', null)
                ->where('student_pagination.next', route('accounts.index', ['student_page' => 2], false))
                ->where('student_pagination.current', 1)
                ->where('student_pagination.last', 2)
                ->where('student_pagination.from', 1)
                ->where('student_pagination.to', 25)
                ->where('student_pagination.total', 26));

        $this->get('/admin/people?student_page=2')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student_records', fn (iterable $records): bool => collect($records)->count() === 1)
                ->where('student_pagination.previous', route('accounts.index', ['student_page' => 1], false))
                ->where('student_pagination.next', null)
                ->where('student_pagination.current', 2)
                ->where('student_pagination.last', 2)
                ->where('student_pagination.from', 26)
                ->where('student_pagination.to', 26)
                ->where('student_pagination.total', 26));
    }

    public function test_student_drawer_loads_the_named_learner_with_published_results_only(): void
    {
        $this->academicUser();
        $student = Student::factory()->create();
        StudentSession::forceCreate([
            'student_id' => $student->id,
            'session_id' => AcademicSession::factory()->create()->id,
            'programme_id' => Programme::factory()->create()->id,
            'level_id' => AcademicLevel::factory()->create(['label' => '300'])->id,
        ]);
        $entry = Enrolment::factory()->create(['student_id' => $student->id]);
        $policy = GradingPolicy::forceCreate(['name' => 'Demo', 'version' => 1, 'rounding_rule' => 'half_up']);
        $key = ['enrolment_id' => $entry->id, 'policy_id' => $policy->id];
        $approver = User::factory()->create();
        Grade::forceCreate($key + [
            'total_percent' => 71,
            'revision' => 1,
            'grade' => 'A',
            'approved_by' => $approver->id,
            'moderation_status' => 'approved',
            'approved_at' => now()->subDay(),
            'published_at' => now()->subHour(),
        ]);
        Grade::forceCreate($key + [
            'total_percent' => 59,
            'revision' => 2,
            'grade' => 'DRAFT',
            'moderation_status' => 'correction_requested',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        $this->get("/admin/people?student=$student->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('student_record.student.id', $student->id)
                ->where('student_record.student.matric_number', $student->matric_number)
                ->where('student_record.student.history_href', route('students.history', $student, absolute: false))
                ->where('student_record.sessions.0.level', '300')
                ->where('student_record.records.0.external_offering_id', $entry->offering->external_offering_id)
                ->where('student_record.records.0.result.grade', 'A')
                ->where('student_record.records.0.result.total_percent', fn (mixed $percent): bool => (float) $percent === 71.0));

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('student_record', null));
    }

    private function lesson(Offering $offering, int $daysAgo): ClassSession
    {
        $starts = now()->subDays($daysAgo)->setTime(9, 0);

        return ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => "Week $daysAgo seminar",
            'status' => ClassStatus::Held,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
        ]);
    }

    private function mark(ClassSession $class, User $officer, Student $learner, AttendanceStatus $status): void
    {
        Attendance::forceCreate([
            'class_id' => $class->id,
            'user_id' => $learner->user_id,
            'status' => $status,
            'method' => AttendanceMethod::Manual,
            'recorded_by' => $officer->id,
            'recorded_at' => $class->ends_at,
        ]);
    }
}
