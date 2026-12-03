<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads, orders and presents the class sessions of a lecturer's allocated offerings.
 */
final class ClassroomSessions
{
    /**
     * @param  list<string>  $offeringIds
     * @return Collection<int, ClassSession>
     */
    public function ordered(array $offeringIds, CarbonImmutable $now): Collection
    {
        return $this->read($offeringIds)
            ->sortBy(fn (ClassSession $session): array => match ($this->state($session, $now)) {
                'live' => [0, $session->starts_at->getTimestamp(), $session->id],
                'scheduled' => [1, $session->starts_at->getTimestamp(), $session->id],
                default => [2, -$session->starts_at->getTimestamp(), $session->id],
            })
            ->values();
    }

    /** @param Collection<int, ClassSession> $sessions */
    public function live(Collection $sessions, CarbonImmutable $now): ?ClassSession
    {
        return $sessions->first(fn (ClassSession $session): bool => $this->state($session, $now) === 'live');
    }

    /**
     * @param  Collection<int, ClassSession>  $sessions
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $sessions, array $codes, array $enrolled, CarbonImmutable $now): array
    {
        return $sessions->map(function (ClassSession $session) use ($codes, $enrolled, $now): array {
            $state = $this->state($session, $now);
            $starts = $session->starts_at->timezone(config('app.timezone'));

            return [
                'id' => $session->id,
                'code' => $codes[$session->offering_id] ?? $session->offering_id,
                'title' => $session->title,
                'starts' => $this->startsLabel($starts, $now),
                'startsAtIso' => $starts->toIso8601String(),
                'duration' => $session->starts_at->diffInMinutes($session->ends_at).' min',
                'mode' => $this->mode($session),
                'modeTone' => $this->conferencing($session) ? 'sky' : 'slate',
                'attendees' => (int) $session->attendees,
                'capacity' => (int) ($enrolled[$session->offering_id] ?? 0),
                'state' => $state,
                'stateLabel' => $this->stateLabel($state),
            ];
        })->values()->all();
    }

    public function state(ClassSession $session, CarbonImmutable $now): string
    {
        if ($session->status === ClassStatus::Cancelled) {
            return 'cancelled';
        }

        if ($session->status === ClassStatus::Scheduled && $session->starts_at->lte($now) && $session->ends_at->gt($now)) {
            return 'live';
        }

        if ($session->status === ClassStatus::Held || $session->ends_at->isPast()) {
            return 'completed';
        }

        return 'scheduled';
    }

    public function stateLabel(string $state): string
    {
        return match ($state) {
            'live' => 'In session',
            'scheduled' => 'Scheduled',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        };
    }

    public function startsLabel(CarbonImmutable $starts, CarbonImmutable $now): string
    {
        $time = $starts->format('H:i');

        return match (true) {
            $starts->isSameDay($now) => "Today, {$time}",
            $starts->isSameDay($now->addDay()) => "Tomorrow, {$time}",
            $starts->isSameDay($now->subDay()) => "Yesterday, {$time}",
            default => $starts->format('d M Y, H:i'),
        };
    }

    /**
     * @param  list<string>  $offeringIds
     * @return Collection<int, ClassSession>
     */
    private function read(array $offeringIds): Collection
    {
        if ($offeringIds === []) {
            return collect();
        }

        return ClassSession::query()
            ->whereIn('offering_id', $offeringIds)
            ->with(['recordingMaterial:id,title,module_id', 'recordingMaterial.module:id,title,offering_id'])
            ->addSelect([
                'attendees' => Attendance::selectRaw('count(*)')
                    ->whereColumn('class_id', 'classes.id')
                    ->where('status', AttendanceStatus::Present->value),
            ])
            ->get();
    }

    private function mode(ClassSession $session): string
    {
        if ($session->meeting_provider !== null) {
            return $session->meeting_provider->label();
        }

        return $session->meeting_url !== null ? 'Conferencing link' : 'In person';
    }

    private function conferencing(ClassSession $session): bool
    {
        return $session->meeting_provider !== null || $session->meeting_url !== null;
    }
}
