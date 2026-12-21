<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingDeliveryMode;
use App\Models\Offering;
use App\Models\User;
use App\Services\Integrations\LibraryProfiles;

/**
 * Everything the lecturer course workspace renders for one allocated offering, composed from the
 * same reads the register and learner surfaces use.
 */
final class CourseWorkspace
{
    public function __construct(
        private readonly WorkspaceOverview $overview,
        private readonly WorkspaceContent $content,
        private readonly WorkspaceAssignments $assignments,
        private readonly WorkspaceGradebook $gradebook,
        private readonly WorkspaceAttendance $attendance,
        private readonly LibraryProfiles $integrations,
    ) {}

    /** @return array<string, mixed> */
    public function build(Offering $offering, User $actor): array
    {
        $offering->loadMissing(['curriculumCourse.course', 'semester.session']);

        $modules = $this->content->lessons($offering);
        $resources = $this->content->resources($offering);
        $assignments = $this->assignments->rows($offering);
        $learners = $this->learners($offering);
        $attendance = $this->attendance->build($offering);

        return [
            'header' => $this->header($offering, $learners, $modules),
            'links' => [
                'courses' => route('lecturer.courses', [], false),
                'integrations' => $this->integrations->href($actor, $offering),
                'preview' => route('learning.index', $offering, false).'?preview=1',
                'roster' => route('lecturer.courses.roster', $offering, false),
                'assignments' => route('lecturer.courses.assignments.index', $offering, false),
                'gradebook' => route('lecturer.gradebook.show', $offering, false),
                'attendance' => route('lecturer.attendance.show', $offering, false),
                'addLesson' => route('lecturer.courses.lessons.save', $offering, false),
            ],
            'defaults' => [
                'position' => (int) max(array_column($modules, 'order') ?: [0]) + 1,
            ],
            'counts' => [
                'content' => count($modules),
                'resources' => count($resources),
            ],
            'overview' => $this->overview->build($offering, $learners, $modules, $resources, $assignments, $attendance['percentage']),
            'content' => $modules,
            'resources' => $resources,
            'gradebook' => $this->gradebook->build($offering),
            'attendance' => $attendance,
            'discussion' => [
                'title' => 'Course forum',
                'copy' => 'Threads, announcements and messages for this course live in the course forum.',
                'href' => route('community.board', $offering, false),
            ],
            'note' => 'Students see only what is published for their course. Draft modules, unpublished assignments and unreleased scores stay invisible to them.',
        ];
    }

    private function learners(Offering $offering): int
    {
        return $offering->enrolments()->where('status', EnrolmentStatus::Registered->value)->count();
    }

    /**
     * @param  list<array<string, mixed>>  $modules
     * @return array{eyebrow: string, title: string, meta: list<string>}
     */
    private function header(Offering $offering, int $learners, array $modules): array
    {
        $code = $offering->curriculumCourse?->course?->code ?? $offering->external_offering_id ?? 'Course';
        $term = $this->term($offering);
        $published = count(array_filter($modules, fn (array $module): bool => $module['published']));
        $meta = [];

        if ($mode = $this->mode($offering->delivery_mode)) {
            $meta[] = $mode;
        }

        $meta[] = $learners.' '.($learners === 1 ? 'student' : 'students');
        $meta[] = $published.' of '.count($modules).' modules published';

        return [
            'eyebrow' => $term === null ? $code : $code.' · '.$term,
            'title' => $offering->curriculumCourse?->title ?? 'Course title pending',
            'meta' => $meta,
        ];
    }

    private function term(Offering $offering): ?string
    {
        $semester = $offering->semester;
        if ($semester?->session === null) {
            return null;
        }

        return $semester->session->label.' · Semester '.$semester->position;
    }

    private function mode(?string $value): ?string
    {
        return match ($value) {
            OfferingDeliveryMode::Online->value => 'Online',
            OfferingDeliveryMode::Blended->value => 'Blended',
            OfferingDeliveryMode::FaceToFace->value => 'Face to face',
            default => null,
        };
    }
}
