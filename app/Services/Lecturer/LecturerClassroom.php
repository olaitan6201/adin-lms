<?php

namespace App\Services\Lecturer;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The lecturer Live classroom: the register of classes across the lecturer's
 * allocated offerings, the one session inside its window, and their recordings.
 */
final class LecturerClassroom
{
    private const NO_ALLOCATIONS = 'No courses are allocated to you this semester.';

    private const NO_CLASSES = 'No classes are scheduled for your courses.';

    private const ALLOCATED = 'Live classes across the courses allocated to you, each with its own meeting link and register.';

    private const NOTE = 'Each class session keeps its own meeting link or provider room and its own attendance register. '
        .'Meeting controls stay inside the provider\'s room; nothing on this page changes a session.';

    public function __construct(
        private readonly LecturerOverviewCourses $courses,
        private readonly ClassroomSessions $sessions,
        private readonly ClassroomRoom $room,
        private readonly ClassroomRecordings $recordings,
    ) {}

    /**
     * @return array{
     *     description: string,
     *     semester: ?string,
     *     room: ?array<string, mixed>,
     *     sessionsBadge: string,
     *     sessions: list<array<string, mixed>>,
     *     recordings: list<array<string, mixed>>,
     *     note: string
     * }
     */
    public function build(User $user): array
    {
        $courses = $this->courses->build($user);
        $now = CarbonImmutable::now();
        $sessions = $this->sessions->ordered($courses['ids'], $now);
        $rows = $this->sessions->rows($sessions, $courses['codes'], $courses['enrolled'], $now);
        $live = $this->sessions->live($sessions, $now);

        return [
            'description' => $this->description($courses['ids'], $rows),
            'semester' => $courses['semester'],
            'room' => $live === null ? null : $this->room->build(
                $live,
                $courses['codes'][$live->offering_id] ?? $live->offering_id,
                (int) ($courses['enrolled'][$live->offering_id] ?? 0),
                $now,
            ),
            'sessionsBadge' => $this->badge($rows),
            'sessions' => $rows,
            'recordings' => $this->recordings->build($sessions, $courses['codes']),
            'note' => self::NOTE,
        ];
    }

    /**
     * @param  list<string>  $offeringIds
     * @param  list<array<string, mixed>>  $rows
     */
    private function description(array $offeringIds, array $rows): string
    {
        if ($offeringIds === []) {
            return self::NO_ALLOCATIONS;
        }

        return $rows === [] ? self::NO_CLASSES : self::ALLOCATED;
    }

    /** @param list<array<string, mixed>> $rows */
    private function badge(array $rows): string
    {
        $upcoming = count(array_filter(
            $rows,
            fn (array $row): bool => $row['state'] === 'live' || $row['state'] === 'scheduled',
        ));

        return $upcoming === 0 ? '' : $upcoming.' scheduled';
    }
}
