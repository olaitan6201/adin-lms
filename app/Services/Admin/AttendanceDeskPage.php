<?php

namespace App\Services\Admin;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Services\Learning\ClassRoster;
use Carbon\CarbonImmutable;

/**
 * Attendance desk reads: the class the register URL names, the register being edited and the
 * institution-wide standing that sits beside it.
 */
final class AttendanceDeskPage
{
    private const WINDOW_DAYS = 30;

    public function __construct(
        private AttendanceStanding $standing,
        private ClassRoster $roster,
    ) {}

    /** @return array<string, mixed> */
    public function read(ClassSession $session): array
    {
        $since = CarbonImmutable::now()->subDays(self::WINDOW_DAYS);

        return [
            'session' => $this->row($this->withCourse($session), $this->tally($session)),
            ...$this->standing->read($since),
        ];
    }

    /** @return array<string, mixed> */
    public function registerData(ClassSession $session, ?string $store = null, ?string $code = null): array
    {
        return [
            'session' => $this->row($this->withCourse($session), $this->tally($session)),
            'participants' => $this->participants($session),
            'store' => $store ?? route('admin.attendance.store', ['session' => $session->id], absolute: false),
            'code' => $code ?? route('admin.attendance.code', ['session' => $session->id], absolute: false),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function participants(ClassSession $session): array
    {
        $marks = $this->roster->marks($session);

        return collect($this->roster->participants($session->offering))
            ->map(fn (array $learner): array => [
                'value' => $learner['value'],
                'name' => $learner['name'],
                'matric' => $learner['matric'],
                'mark' => $marks[$learner['value']] ?? '',
            ])
            ->all();
    }

    private function withCourse(ClassSession $session): ClassSession
    {
        return $session->loadMissing('offering.curriculumCourse.course:id,code');
    }

    /**
     * @param  array{present: int, absent: int, excused: int, manual: int, provider: int}  $tally
     * @return array<string, mixed>
     */
    private function row(ClassSession $session, array $tally): array
    {
        $timezone = config('app.timezone');
        $starts = $session->starts_at->timezone($timezone);
        $ends = $session->ends_at->timezone($timezone);

        return [
            'id' => $session->id,
            'course' => $this->course($session),
            'title' => $session->title,
            'date' => $starts->format('d M Y'),
            'time' => $starts->format('H:i').' - '.$ends->format('H:i'),
            'method' => $this->method($tally),
            'state' => $this->state($session),
            'code' => $session->session_code,
            'present' => $tally['present'],
            'absent' => $tally['absent'],
            'excused' => $tally['excused'],
        ];
    }

    private function course(ClassSession $session): string
    {
        return $session->offering?->curriculumCourse?->course?->code
            ?? (string) $session->offering?->external_offering_id;
    }

    /**
     * @param  array{present: int, absent: int, excused: int, manual: int, provider: int, checkin: int}  $tally
     */
    private function method(array $tally): string
    {
        $sources = array_filter([
            'Manual' => $tally['manual'] > 0,
            'Provider' => $tally['provider'] > 0,
            'Check-in' => $tally['checkin'] > 0,
        ]);

        return $sources === [] ? 'No marks' : implode(' + ', array_keys($sources));
    }

    /**
     * @return array{present: int, absent: int, excused: int, manual: int, provider: int, checkin: int}
     */
    private function tally(ClassSession $session): array
    {
        $marks = Attendance::query()->where('class_id', $session->id)->get(['status', 'method']);

        return [
            'present' => $marks->where('status', AttendanceStatus::Present)->count(),
            'absent' => $marks->where('status', AttendanceStatus::Absent)->count(),
            'excused' => $marks->where('status', AttendanceStatus::Excused)->count(),
            'manual' => $marks->where('method', AttendanceMethod::Manual)->count(),
            'provider' => $marks->where('method', AttendanceMethod::Provider)->count(),
            'checkin' => $marks->where('method', AttendanceMethod::CheckIn)->count(),
        ];
    }

    private function state(ClassSession $session): string
    {
        $now = CarbonImmutable::now();

        return match (true) {
            $session->status === ClassStatus::Cancelled => 'cancelled',
            $session->status === ClassStatus::Held || $session->ends_at->isBefore($now) => 'closed',
            $session->starts_at->isBefore($now) => 'open',
            default => 'scheduled',
        };
    }
}
