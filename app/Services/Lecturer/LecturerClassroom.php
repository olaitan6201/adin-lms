<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Http\Resources\Lecturer\ClassroomSessionResource;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Services\Admin\ClassroomArchive;
use App\Services\Admin\ClassroomDeskPage;
use App\Services\Lookups\OfferingLabels;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * The lecturer Live classroom: the shared classroom read, scoped to the one offering
 * the lecturer teaches through the chosen route.
 */
final class LecturerClassroom
{
    public function __construct(
        private readonly ClassroomDeskPage $desk,
        private readonly ClassroomArchive $archive,
    ) {}

    /** @return array<string, mixed> */
    public function build(Offering $offering): array
    {
        $now = CarbonImmutable::now();
        $sessions = $this->desk->sessions([$offering->id]);
        $audiences = $this->desk->audiences($sessions);
        $live = $sessions->first(fn (ClassSession $session): bool => $session->status === ClassStatus::Scheduled
            && $session->starts_at->lte($now) && $session->ends_at->gt($now));

        return [
            'sessions' => $sessions->map(fn (ClassSession $session): array => (new ClassroomSessionResource(
                $session, $now, true, true, true,
                $audiences->get(AuditLog::subject($session), ClassAnnouncementAudience::None),
            ))->resolve())->values()->all(),
            'room' => $live === null ? null : $this->desk->room($live, $now),
            'archive' => ['recordings' => $this->archive->read($sessions, true, $this->workspaceResource())],
            'store' => route('lecturer.classroom.store', ['offering' => $offering->id], absolute: false),
            'offeringLookup' => route('lecturer.classroom.offerings', absolute: false),
            'scope' => [
                'id' => (string) $offering->external_offering_id,
                'label' => OfferingLabels::label($offering),
            ],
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

    /** @return Closure(ClassSession, LearningMaterial): string */
    private function workspaceResource(): Closure
    {
        return fn (ClassSession $session, LearningMaterial $material): string => route('lecturer.courses.show', ['offering' => $session->offering_id], absolute: false)
            .'?tab=resources&module='.$material->module_id.'&q='.urlencode($material->title);
    }
}
