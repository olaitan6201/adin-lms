<?php

namespace App\Services\Learning;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use Illuminate\Support\Collection;

final class ClassroomWorkspace
{
    public function __construct(
        private LearningPolicy $policy,
        private ClassRegister $register,
        private ClassroomMeeting $meeting,
    ) {}

    public function props(Offering $offering, User $user, bool $staff): array
    {
        $materials = LearningMaterial::with('module')
            ->when(! $staff, fn ($q) => $q->whereIn('module_id', LessonAccess::unlocked($user->id)))
            ->whereHas('module', fn ($q) => $q->where('offering_id', $offering->id))
            ->get()
            ->filter(
                fn ($m) => $staff || ($this->policy->released($m) && $this->policy->released($m->module)),
            )
            ->keyBy('id');
        $sessions = ClassSession::withCasts(['mark' => AttendanceStatus::class])
            ->where('offering_id', $offering->id)
            ->when($staff, fn ($query) => $query->with('updatedBy:id,full_name'))
            ->addSelect([
                'mark' => Attendance::select('status')
                    ->whereColumn('class_id', 'classes.id')
                    ->where('user_id', $user->id),
            ])
            ->orderBy('starts_at')
            ->get();

        return [
            'base' => route('learning.index', $offering),
            'title' => $offering->curriculumCourse?->title ?? $offering->external_offering_id,
            // The retired course overview now lives with each audience: staff keep the authoring desk, a
            // learner returns to the player that carries their own released lessons.
            'overview' => $staff ? route('learning.index', $offering) : route('student.courses.play', $offering),
            'board' => route('community.board', $offering),
            'staff' => $staff,
            'classStatuses' => array_column(ClassStatus::cases(), 'value'),
            'attendanceStatuses' => array_column(AttendanceStatus::cases(), 'value'),
            'percentage' => $this->register->percentage($sessions),
            'participants' => $staff ? $this->participants($offering) : [],
            'materials' => $staff ? $materials->values()->map->only(['id', 'title']) : [],
            'sessions' => $sessions->map(
                fn ($s) => [
                    ...$s->only(['id', 'title', 'starts_at', 'ends_at']),
                    // The authoring desk posts the counter back and reads the name; a learner has no write to date.
                    ...($staff ? [
                        'revision' => (int) $s->revision,
                        'last_edited_by' => $s->updatedBy?->full_name,
                    ] : []),
                    'accepts_marks' => $s->status !== ClassStatus::Cancelled,
                    'status' => $s->status->value,
                    'mark' => $s->mark?->value,
                    'questionsUrl' => route('learning.questions.index', ['offering' => $offering->id, 'session' => $s->id], absolute: false),
                    'meeting_url' => $s->status !== ClassStatus::Cancelled ? $s->meeting_url : null,
                    'meeting' => $this->meeting->view(
                        $s->status !== ClassStatus::Cancelled ? $s->meeting_provider : null,
                        $s->status !== ClassStatus::Cancelled ? $s->meeting_url : null,
                    ),
                    'recording_material_id' => $materials->has($s->recording_material_id)
                        ? $s->recording_material_id
                        : null,
                ],
            ),
        ];
    }

    private function participants(Offering $offering): Collection
    {
        $students = Enrolment::join('students', 'students.id', '=', 'enrolments.student_id')
            ->where('offering_id', $offering->id)
            ->where('enrolments.status', EnrolmentStatus::Registered)
            ->select('students.user_id');
        $staff = TeachingAllocation::join(
            'lecturers',
            'lecturers.id',
            '=',
            'teaching_allocations.lecturer_id',
        )
            ->where('offering_id', $offering->id)
            ->select('lecturers.user_id');

        return User::whereIn('id', $students->union($staff))
            ->orderBy('full_name')
            ->get(['id', 'full_name']);
    }
}
