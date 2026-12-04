<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The register a lecturer takes for each scheduled class in one offering, with the marks and the
 * source recorded against it.
 */
final class AttendanceRegisters
{
    /** @return array{rows: list<array<string, mixed>>, weekCount: int, openSessionId: string|null} */
    public function read(Offering $offering): array
    {
        $now = CarbonImmutable::now();
        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->where('status', '!=', ClassStatus::Cancelled->value)
            ->orderBy('starts_at')
            ->get(['id', 'title', 'status', 'starts_at', 'ends_at']);
        $marks = Attendance::query()
            ->whereIn('class_id', $sessions->modelKeys())
            ->get(['class_id', 'status', 'method'])
            ->groupBy('class_id');
        $course = $this->course($offering);

        return [
            'rows' => $sessions
                ->map(fn (ClassSession $session): array => $this->row(
                    $session,
                    $marks->get($session->id, collect()),
                    $course,
                ))
                ->all(),
            'weekCount' => $this->weekCount($sessions, $now),
            'openSessionId' => $this->target($sessions, $now)?->id,
        ];
    }

    /**
     * The register opens on the live class, else the next scheduled one, else the most recent
     * class that still keeps a register.
     *
     * @param  Collection<int, ClassSession>  $sessions
     */
    private function target(Collection $sessions, CarbonImmutable $now): ?ClassSession
    {
        $live = $sessions->first(fn (ClassSession $session): bool => $session->starts_at->lte($now)
            && $session->ends_at->gt($now));

        if ($live !== null) {
            return $live;
        }

        return $sessions->first(fn (ClassSession $session): bool => $session->ends_at->gt($now))
            ?? $sessions->last();
    }

    /** @param  Collection<int, ClassSession>  $sessions */
    private function weekCount(Collection $sessions, CarbonImmutable $now): int
    {
        $start = $now->startOfWeek();
        $end = $now->endOfWeek();

        return $sessions->filter(fn (ClassSession $session): bool => $session->starts_at->between($start, $end))->count();
    }

    /**
     * @param  Collection<int, Attendance>  $marks
     * @return array<string, mixed>
     */
    private function row(ClassSession $session, Collection $marks, string $course): array
    {
        $timezone = config('app.timezone');
        $starts = $session->starts_at->timezone($timezone);
        $ends = $session->ends_at->timezone($timezone);
        $state = $this->state($session);

        return [
            'id' => $session->id,
            'title' => $session->title,
            'course' => $course,
            'date' => $starts->format('d M Y'),
            'time' => $starts->format('H:i').' - '.$ends->format('H:i'),
            'method' => $this->method($marks),
            'methodTone' => $marks->where('method', AttendanceMethod::CheckIn)->isNotEmpty() ? 'qr' : 'manual',
            'present' => $marks->where('status', AttendanceStatus::Present)->count(),
            'absent' => $marks->where('status', AttendanceStatus::Absent)->count(),
            'state' => $state,
            'action' => $state === 'scheduled' ? 'Plan' : 'Register',
            'registerUrl' => route('lecturer.attendance.register.data', ['session' => $session->id], absolute: false),
        ];
    }

    /** @param  Collection<int, Attendance>  $marks */
    private function method(Collection $marks): string
    {
        $sources = array_filter([
            'Manual' => $marks->where('method', AttendanceMethod::Manual)->isNotEmpty(),
            'Provider' => $marks->where('method', AttendanceMethod::Provider)->isNotEmpty(),
            'Check-in' => $marks->where('method', AttendanceMethod::CheckIn)->isNotEmpty(),
        ]);

        return $sources === [] ? 'No marks' : implode(' + ', array_keys($sources));
    }

    private function state(ClassSession $session): string
    {
        $now = CarbonImmutable::now();

        return match (true) {
            $session->status === ClassStatus::Held || $session->ends_at->isBefore($now) => 'closed',
            $session->starts_at->isBefore($now) => 'open',
            default => 'scheduled',
        };
    }

    private function course(Offering $offering): string
    {
        $offering->loadMissing('curriculumCourse.course:id,code');

        return $offering->curriculumCourse?->course?->code
            ?? (string) $offering->external_offering_id;
    }
}
