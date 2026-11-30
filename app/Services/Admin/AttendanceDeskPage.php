<?php

namespace App\Services\Admin;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Services\Learning\ClassRoster;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Attendance desk reads: class registers, per-student standing and the register being edited.
 */
final class AttendanceDeskPage
{
    private const WINDOW_DAYS = 30;

    private const SESSION_LIMIT = 12;

    public function __construct(
        private AttendanceStanding $standing,
        private ClassRoster $roster,
    ) {}

    /** @return array<string, mixed> */
    public function read(?ClassSession $session = null): array
    {
        $since = CarbonImmutable::now()->subDays(self::WINDOW_DAYS);
        $rows = $this->sessions($since);

        return [
            'attendanceSessions' => $rows,
            'base' => route('admin.attendance', absolute: false),
            'register' => $session === null ? null : $this->register($session, $rows),
            ...$this->standing->read($since),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function sessions(CarbonImmutable $since): array
    {
        return ClassSession::query()
            ->with(['offering.curriculumCourse.course:id,code'])
            ->addSelect([
                'present' => $this->counter(AttendanceStatus::Present),
                'absent' => $this->counter(AttendanceStatus::Absent),
                'excused' => $this->counter(AttendanceStatus::Excused),
                'manual' => $this->counter(AttendanceMethod::Manual, 'method'),
                'provider' => $this->counter(AttendanceMethod::Provider, 'method'),
                'checkin' => $this->counter(AttendanceMethod::CheckIn, 'method'),
            ])
            ->where('starts_at', '>=', $since)
            ->orderByDesc('starts_at')
            ->limit(self::SESSION_LIMIT)
            ->get()
            ->map(fn (ClassSession $session): array => $this->row($session, $this->tally($session)))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function register(ClassSession $session, array $rows): array
    {
        $listed = collect($rows)->firstWhere('id', $session->id);

        return [
            'session' => $listed ?? $this->row(
                $session->loadMissing('offering.curriculumCourse.course:id,code'),
                $this->tally($session),
            ),
            'participants' => $this->participants($session),
            'store' => route('admin.attendance.store', ['session' => $session->id], absolute: false),
            'code' => route('admin.attendance.code', ['session' => $session->id], absolute: false),
            'close' => route('admin.attendance', absolute: false),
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

    private function counter(AttendanceStatus|AttendanceMethod $value, string $column = 'status'): Builder
    {
        return Attendance::selectRaw('count(*)')
            ->whereColumn('class_id', 'classes.id')
            ->where($column, $value->value);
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
        if ($session->offsetExists('present')) {
            return [
                'present' => (int) $session->present,
                'absent' => (int) $session->absent,
                'excused' => (int) $session->excused,
                'manual' => (int) $session->manual,
                'provider' => (int) $session->provider,
                'checkin' => (int) $session->checkin,
            ];
        }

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
