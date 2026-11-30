<?php

namespace App\Services\Learning;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a learner sees before they type a code: the classes of theirs that are open right now.
 */
final class CheckInDeskPage
{
    public function __construct(private ClassCheckIn $checkIn) {}

    /** @return array{open: list<array<string, mixed>>} */
    public function read(User $learner): array
    {
        return [
            'open' => array_map(
                fn (ClassSession $session): array => $this->row($session, $learner),
                $this->checkIn->openFor($learner),
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function row(ClassSession $session, User $learner): array
    {
        $timezone = config('app.timezone');
        $ends = $session->ends_at->timezone($timezone);
        $mark = Attendance::where('class_id', $session->id)->where('user_id', $learner->id)->first();

        return [
            'id' => $session->id,
            'course' => $session->offering?->curriculumCourse?->course?->code
                ?? (string) $session->offering?->external_offering_id,
            'title' => $session->title,
            'window' => $session->starts_at->timezone($timezone)->format('H:i').'–'.$ends->format('H:i'),
            'closing_in' => max(0, (int) CarbonImmutable::now()->diffInMinutes($ends, false)),
            'marked' => $mark?->status->value,
        ];
    }
}
