<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\MaterialVersion;
use App\Models\TeachingAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class ClassroomDeskPage
{
    /** @return array{sessions: list<array<string, mixed>>, room: array<string, mixed>|null, archive: array{recordings: list<array<string, mixed>>}} */
    public function read(): array
    {
        $now = CarbonImmutable::now();

        $sessions = ClassSession::query()
            ->with(['offering.curriculumCourse.course:id,code', 'recordingMaterial:id,title,module_id', 'recordingMaterial.module:id,title'])
            ->addSelect([
                'attendees' => Attendance::selectRaw('count(*)')
                    ->whereColumn('class_id', 'classes.id')
                    ->where('status', AttendanceStatus::Present->value),
                'capacity' => Enrolment::selectRaw('count(*)')
                    ->whereColumn('offering_id', 'classes.offering_id')
                    ->where('status', EnrolmentStatus::Registered->value),
            ])
            ->orderBy('starts_at')
            ->get();

        $rows = $sessions->map(fn (ClassSession $session): array => $this->session($session, $now))->values()->all();
        $live = $sessions->first(
            fn (ClassSession $session): bool => $session->status !== ClassStatus::Cancelled
                && $session->starts_at->isPast()
                && $session->ends_at->isFuture(),
        );

        return [
            'sessions' => $rows,
            'room' => $live === null ? null : $this->room($live, $now),
            'archive' => ['recordings' => $this->recordings($sessions)],
        ];
    }

    /** @return array<string, mixed> */
    private function session(ClassSession $session, CarbonImmutable $now): array
    {
        $starts = $session->starts_at->timezone(config('app.timezone'));

        return [
            'id' => $session->id,
            'title' => $session->title,
            'course' => $session->offering?->curriculumCourse?->course?->code ?? (string) $session->offering?->external_offering_id,
            'starts' => $this->startsLabel($starts, $now),
            'duration' => $session->starts_at->diffInMinutes($session->ends_at).' min',
            'mode' => match (true) {
                $session->meeting_url !== null => 'Conferencing link',
                $session->recording_material_id !== null => 'Recording available',
                default => 'In person',
            },
            'attendees' => (int) $session->attendees,
            'capacity' => (int) $session->capacity,
            'state' => match (true) {
                $session->status === ClassStatus::Cancelled => 'cancelled',
                $session->status === ClassStatus::Held || $session->ends_at->isPast() => 'completed',
                default => 'scheduled',
            },
            'details' => [
                'date' => $starts->format('Y-m-d'),
                'start' => $starts->format('H:i'),
                'meetingLink' => (string) $session->meeting_url,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function room(ClassSession $session, CarbonImmutable $now): array
    {
        $presenter = TeachingAllocation::query()
            ->where('offering_id', $session->offering_id)
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->orderBy('users.full_name')
            ->value('users.full_name');

        return [
            'title' => $session->title,
            'elapsed' => $session->starts_at->diffForHumans($now, true, short: true),
            'presenter' => $presenter === null ? 'No lecturer is allocated to this session' : "{$presenter} is presenting",
            'joined' => (string) $session->attendees,
            'enrolled' => 'of '.$session->capacity.' enrolled joined',
        ];
    }

    /** @param  Collection<int, ClassSession>  $sessions */
    private function recordings($sessions): array
    {
        return $sessions
            ->filter(fn (ClassSession $session): bool => $session->recordingMaterial !== null)
            ->map(function (ClassSession $session): array {
                $material = $session->recordingMaterial;
                $version = MaterialVersion::query()
                    ->where('material_id', $material->id)
                    ->orderByDesc('revision')
                    ->first();

                return [
                    'id' => $material->id,
                    'title' => $material->title,
                    'course' => $session->offering?->curriculumCourse?->course?->code ?? (string) $session->offering?->external_offering_id,
                    'date' => $session->starts_at->timezone(config('app.timezone'))->format('d M Y'),
                    'length' => '—',
                    'views' => '—',
                    'transcript' => $version?->transcript,
                    'modules' => $material->module === null ? [] : [
                        ['id' => $material->module->id, 'title' => $material->module->title],
                    ],
                ];
            })
            ->values()
            ->all();
    }

    private function startsLabel(CarbonImmutable $starts, CarbonImmutable $now): string
    {
        $label = $starts->format('H:i');

        return match (true) {
            $starts->isSameDay($now) => "Today, {$label}",
            $starts->isSameDay($now->addDay()) => "Tomorrow, {$label}",
            $starts->isSameDay($now->subDay()) => "Yesterday, {$label}",
            default => $starts->format('d M Y, H:i'),
        };
    }
}
