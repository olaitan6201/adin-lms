<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassroomAuditAction;
use App\Enums\Learning\ClassStatus;
use App\Http\Resources\Admin\ClassroomSessionResource;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use App\Services\Lookups\OfferingLabels;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class ClassroomDeskPage
{
    public function __construct(
        private ClassroomArchive $archive,
        private ClassroomMeeting $meeting,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $actor, Offering $offering): array
    {
        $now = CarbonImmutable::now();
        $readContent = $actor->can('view-admin-content');
        $writeContent = $actor->can('edit-academic-core');
        $attendance = $actor->can('view-admin-assessments');
        $sessions = $this->sessions([$offering->id]);
        $audiences = $this->audiences($sessions);
        $live = $sessions->first(fn (ClassSession $session): bool => $session->status === ClassStatus::Scheduled
            && $session->starts_at->lte($now) && $session->ends_at->gt($now));

        return [
            'sessions' => $sessions->map(fn (ClassSession $session): array => (new ClassroomSessionResource(
                $session, $now, $readContent, $writeContent, $attendance,
                $audiences->get(AuditLog::subject($session), ClassAnnouncementAudience::None),
            ))->resolve())->values()->all(),
            'room' => $live === null ? null : $this->room($live, $now),
            'archive' => ['recordings' => $this->archive->read($sessions, $readContent)],
            'scope' => [
                'id' => (string) $offering->external_offering_id,
                'label' => OfferingLabels::label($offering),
            ],
        ];
    }

    /**
     * The class rows shared by the scoped desk and the lecturer classroom.
     *
     * @param  list<string>  $offeringIds
     * @return Collection<int, ClassSession>
     */
    public function sessions(array $offeringIds): Collection
    {
        if ($offeringIds === []) {
            return collect();
        }

        return ClassSession::query()
            ->whereIn('offering_id', $offeringIds)
            ->with(['offering.curriculumCourse.course:id,code', 'recordingMaterial:id,title,module_id', 'recordingMaterial.module:id,title,offering_id', 'updatedBy:id,full_name'])
            ->addSelect([
                'attendees' => Attendance::selectRaw('count(*)')
                    ->whereColumn('class_id', 'classes.id')
                    ->where('status', AttendanceStatus::Present->value),
                'capacity' => Enrolment::selectRaw('count(*)')
                    ->whereColumn('offering_id', 'classes.offering_id')
                    ->where('status', EnrolmentStatus::Registered->value),
            ])
            ->orderBy('starts_at')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ClassSession>  $sessions
     * @return Collection<string, ClassAnnouncementAudience>
     */
    public function audiences(Collection $sessions): Collection
    {
        if ($sessions->isEmpty()) {
            return collect();
        }

        return AuditLog::query()
            ->whereIn('subject_key', $sessions->map(fn (ClassSession $session): string => AuditLog::subject($session)))
            ->whereIn('action', array_column(ClassroomAuditAction::cases(), 'value'))
            ->whereNotNull('details->announcement')->orderByDesc('occurred_at')->orderByDesc('id')
            ->get(['subject_key', 'details'])->unique('subject_key')->mapWithKeys(
                fn (AuditLog $entry): array => [$entry->subject_key => ClassAnnouncementAudience::from($entry->details['announcement'])],
            );
    }

    /** @return array<string, mixed> */
    public function room(ClassSession $session, CarbonImmutable $now): array
    {
        $presenter = TeachingAllocation::query()
            ->where('offering_id', $session->offering_id)
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->orderBy('users.full_name')->value('users.full_name');

        return [
            'id' => $session->id,
            'title' => $session->title,
            'elapsed' => $session->starts_at->diffForHumans($now, true, short: true),
            'presenter' => $presenter === null ? 'No lecturer is allocated to this session' : 'Allocated lecturer: '.$presenter,
            'joined' => $session->attendees.' marked present',
            'enrolled' => 'of '.$session->capacity.' registered learners; not a connected count',
            'meetingUrl' => $session->meeting_url,
            'meeting' => $this->meeting->view($session->meeting_provider, $session->meeting_url),
            'startsAt' => $session->starts_at->toIso8601String(),
            'questionsUrl' => route('learning.questions.index', ['offering' => $session->offering_id, 'session' => $session->id], absolute: false),
        ];
    }
}
