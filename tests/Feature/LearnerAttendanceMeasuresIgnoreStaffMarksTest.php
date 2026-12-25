<?php

namespace Tests\Feature;

use App\Enums\Learning\AttendanceStatus;
use App\Models\Attendance;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\InsightCase;

/**
 * The register is allowed to hold a class lecturer's own presence, and the institutional bridge already writes
 * one from an online session, so a measure that reads the table by class alone counts staff as students. Each
 * figure here is captured before the staff row exists and again after it lands: a learner measure that counts
 * the lecturer shows up as a changed number rather than as a value nobody checked.
 */
final class LearnerAttendanceMeasuresIgnoreStaffMarksTest extends InsightCase
{
    private const OFFERING = 'DEMO-CSC101-2026-1';

    public function test_a_lecturers_own_row_moves_no_learner_attendance_figure(): void
    {
        $offering = $this->lookup('offerings', 'external_offering_id', self::OFFERING);
        $class = $this->heldClass($offering);
        $this->mark($class, $this->account('DEMO-ADA'), AttendanceStatus::Present);
        $this->mark($class, $this->account('DEMO-TUNDE'), AttendanceStatus::Absent);
        $before = $this->figures($offering, $class);

        $this->mark($class, $this->account('DEMO-L1'), AttendanceStatus::Present);

        $this->assertSame($before, $this->figures($offering, $class));
    }

    public function test_the_staff_row_is_really_present_while_the_learner_measures_stay_short_of_it(): void
    {
        $offering = $this->lookup('offerings', 'external_offering_id', self::OFFERING);
        $class = $this->heldClass($offering);
        $this->mark($class, $this->account('DEMO-ADA'), AttendanceStatus::Present);
        $this->mark($class, $this->account('DEMO-L1'), AttendanceStatus::Present);

        $this->assertSame(2, Attendance::query()->where('class_id', $class)->where('status', 'present')->count());
        $figures = $this->figures($offering, $class);
        $this->assertSame(1, $figures['admin desk']['present'], 'The desk tallied the lecturer as a learner.');
        $this->assertSame(1, $figures['classroom']['attendees'], 'The room counted the lecturer among attendees.');
        $this->assertSame(1, $figures['registers']['present'], 'The register row counted the lecturer as present.');
        $this->assertSame([['counted' => 1, 'total' => 1]], array_map(
            fn (array $learner): array => ['counted' => $learner['counted'], 'total' => $learner['total']],
            $figures['admin desk']['learners'],
        ), 'The per-student history grew a lecturer row.');
        $this->assertSame(1, array_sum(array_column($figures['admin desk']['bands'], 'count')));
        $this->assertSame(1, $figures['registers']['sessionCount']);
        $this->assertSame(100.0, $figures['workspace']['percentage']);
        $this->assertSame(1, $figures['workspace']['marked'], 'The workspace tallied the lecturer as a learner.');
        $this->assertSame(1, $figures['workspace']['present']);
    }

    /** @return array<string, array<string, mixed>> */
    private function figures(string $offering, string $class): array
    {
        return [
            'admin desk' => $this->adminDesk($class),
            'classroom' => $this->classroom($offering, $class),
            'workspace' => $this->workspace($offering),
            'registers' => $this->registers($offering, $class),
        ];
    }

    /** @return array<string, mixed> */
    private function adminDesk(string $class): array
    {
        $this->loginAs('officer');
        $page = $this->data("/admin/attendance/$class/register");

        return [
            'present' => $page['session']['present'],
            'absent' => $page['session']['absent'],
            'excused' => $page['session']['excused'],
            'method' => $page['session']['method'],
            'sessionCount' => $page['sessionCount'],
            'bands' => $page['bands'],
            'learners' => $page['learners'],
        ];
    }

    /** @return array<string, mixed> */
    private function classroom(string $offering, string $class): array
    {
        $this->loginAs('officer');
        $page = $this->data("/admin/classroom/$offering");
        $row = collect($page['sessions'])->firstWhere('id', $class);

        return [
            'attendees' => $row['attendees'] ?? null,
            'joined' => $page['room']['joined'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function workspace(string $offering): array
    {
        $this->loginAs('lecturer');
        $panel = $this->data("/lecturer/courses/$offering")['workspace'];
        $held = collect($panel['attendance']['rows'])->firstWhere('status', 'held');

        return [
            'percentage' => $panel['attendance']['percentage'],
            'marked' => $held['marked'] ?? null,
            'present' => $held['present'] ?? null,
            'attention' => array_column($panel['overview']['attention'] ?? [], 'title'),
        ];
    }

    /** @return array<string, mixed> */
    private function registers(string $offering, string $class): array
    {
        $this->loginAs('lecturer');
        $desk = $this->data("/lecturer/attendance/$offering")['desk'];
        $row = collect($desk['registers'])->firstWhere('id', $class);

        return [
            'present' => $row['present'] ?? null,
            'absent' => $row['absent'] ?? null,
            'method' => $row['method'] ?? null,
            'bands' => $desk['bands'],
            'below' => $desk['below'],
            'learners' => array_column($desk['learners'], 'matric'),
            'sessionCount' => $desk['sessionCount'],
        ];
    }

    private function heldClass(string $offering): string
    {
        return $this->record('classes', [
            'offering_id' => $offering,
            'title' => 'Week 5 seminar',
            'status' => 'held',
            'starts_at' => now()->subDays(2)->setTime(9, 0),
            'ends_at' => now()->subDays(2)->setTime(10, 0),
        ]);
    }

    private function mark(string $class, string $user, AttendanceStatus $status): void
    {
        $this->record('attendance', [
            'class_id' => $class,
            'user_id' => $user,
            'status' => $status->value,
            'method' => 'manual',
            'recorded_by' => $this->account('DEMO-L1'),
            'recorded_at' => now(),
        ]);
    }

    /** The user behind a stable institutional key: a matriculated learner or a staff number. */
    private function account(string $key): string
    {
        $column = str_starts_with($key, 'DEMO-L') ? 'staff_number' : 'external_student_id';
        $table = $column === 'staff_number' ? 'lecturers' : 'students';

        return (string) DB::table($table)->where($column, $key)->value('user_id');
    }

    /** @return string the row's primary key */
    private function lookup(string $table, string $column, string $value): string
    {
        $id = DB::table($table)->where($column, $value)->value('id');
        $this->assertNotNull($id, "No $table with $column = $value.");

        return (string) $id;
    }
}
