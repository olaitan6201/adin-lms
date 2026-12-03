<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Http\Resources\Lecturer\ClassroomSessionResource;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Services\Admin\ClassroomArchive;
use App\Services\Admin\ClassroomDeskPage;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * The lecturer Live classroom: the shared classroom read, scoped to the offerings
 * the lecturer is allocated to this semester.
 */
final class LecturerClassroom
{
    private const NO_ALLOCATIONS = 'No courses are allocated to you this semester.';

    private const NO_CLASSES = 'No classes are scheduled for your courses.';

    private const ALLOCATED = 'Live classes across the courses allocated to you, each with its own meeting link and register.';

    public function __construct(
        private readonly LecturerOverviewCourses $courses,
        private readonly ClassroomDeskPage $desk,
        private readonly ClassroomArchive $archive,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $courses = $this->courses->build($user);
        $now = CarbonImmutable::now();
        $sessions = $this->desk->sessions($courses['ids']);
        $audiences = $this->desk->audiences($sessions);
        $live = $sessions->first(fn (ClassSession $session): bool => $session->status === ClassStatus::Scheduled
            && $session->starts_at->lte($now) && $session->ends_at->gt($now));

        return [
            'description' => $this->description($courses['ids'], $sessions),
            'sessions' => $sessions->map(fn (ClassSession $session): array => (new ClassroomSessionResource(
                $session, $now, true, true, true,
                $audiences->get(AuditLog::subject($session), ClassAnnouncementAudience::None),
            ))->resolve())->values()->all(),
            'room' => $live === null ? null : $this->desk->room($live, $now),
            'archive' => ['recordings' => $this->archive->read($sessions, true, $this->workspaceResource())],
            'store' => route('lecturer.classroom.store', absolute: false),
            'offeringLookup' => route('lecturer.classroom.offerings', absolute: false),
            'scope' => null,
            'attendanceSessionId' => $this->attendanceTarget($sessions, $now)?->id,
        ];
    }

    /**
     * The register opens on the live class, else the next scheduled one, else the most
     * recent class that still keeps a register.
     *
     * @param  Collection<int, ClassSession>  $sessions
     */
    private function attendanceTarget(Collection $sessions, CarbonImmutable $now): ?ClassSession
    {
        return $sessions->first(fn (ClassSession $session): bool => $session->status === ClassStatus::Scheduled
            && $session->starts_at->lte($now) && $session->ends_at->gt($now))
            ?? $sessions->first(fn (ClassSession $session): bool => $session->status === ClassStatus::Scheduled
                && $session->ends_at->gt($now))
            ?? $sessions->filter(fn (ClassSession $session): bool => $session->status !== ClassStatus::Cancelled)->last();
    }

    /**
     * @param  list<string>  $offeringIds
     * @param  Collection<int, ClassSession>  $sessions
     */
    private function description(array $offeringIds, Collection $sessions): string
    {
        if ($offeringIds === []) {
            return self::NO_ALLOCATIONS;
        }

        return $sessions->isEmpty() ? self::NO_CLASSES : self::ALLOCATED;
    }

    /** @return Closure(ClassSession, LearningMaterial): string */
    private function workspaceResource(): Closure
    {
        return fn (ClassSession $session, LearningMaterial $material): string => route('lecturer.courses.show', ['offering' => $session->offering_id], absolute: false)
            .'?tab=resources&module='.$material->module_id.'&q='.urlencode($material->title);
    }
}
