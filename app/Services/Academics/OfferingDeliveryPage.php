<?php

namespace App\Services\Academics;

use App\Enums\PermissionCode;
use App\Enums\TeachingPlanStatus;
use App\Models\CurriculumCourse;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OfferingDeliveryPage
{
    public function __construct(private ScopedAuthority $authority) {}

    /**
     * @return array{
     *     offerings: Collection<int, object>, entries: Collection<int, object>,
     *     terms: Collection<int, object>, modes: list<string>, pendingPlans: Collection<int, object>
     * }
     */
    public function read(User $user): array
    {
        abort_unless($this->authority->institutionAllows($user, PermissionCode::OfferingsManage), 403);

        return [
            'offerings' => $this->offerings(),
            'entries' => $this->entries(),
            'terms' => $this->terms(),
            'modes' => OfferingLifecycle::MODES,
            'pendingPlans' => $this->pendingPlans(),
        ];
    }

    /** @return Collection<int, object> */
    private function offerings(): Collection
    {
        return DB::table('offerings')
            ->orderBy('external_offering_id')
            ->get([
                'id',
                'external_offering_id',
                'status',
                'curriculum_course_id',
                'semester_id',
                'section',
                'delivery_mode',
                'copied_from',
            ]);
    }

    /** @return Collection<int, object> */
    private function entries(): Collection
    {
        return CurriculumCourse::eligibleForDelivery()
            ->join('curricula', 'curricula.id', '=', 'curriculum_courses.curriculum_id')
            ->join('courses', 'courses.id', '=', 'curriculum_courses.course_id')
            ->join('programmes', 'programmes.id', '=', 'curricula.programme_id')
            ->leftJoin('course_revisions', 'course_revisions.id', '=', 'curriculum_courses.course_revision_id')
            ->orderBy('courses.code')->orderBy('curriculum_courses.id')
            ->toBase()
            ->get(['curriculum_courses.id', DB::raw('COALESCE(course_revisions.title, curriculum_courses.title) AS title'),
                'courses.code', 'curricula.version', 'programmes.name']);
    }

    /** @return Collection<int, object> */
    private function terms(): Collection
    {
        return DB::table('semesters')
            ->join('academic_sessions', 'semesters.session_id', '=', 'academic_sessions.id')
            ->orderByDesc('semesters.starts_on')
            ->get(['semesters.id', 'academic_sessions.label', 'semesters.position']);
    }

    /** @return Collection<int, object> */
    private function pendingPlans(): Collection
    {
        return DB::table('teaching_plans')
            ->join('offerings', 'offerings.id', '=', 'teaching_plans.offering_id')
            ->where('teaching_plans.status', TeachingPlanStatus::Submitted)
            ->orderBy('teaching_plans.submitted_at')
            ->get(['teaching_plans.offering_id', 'offerings.external_offering_id', 'teaching_plans.revision']);
    }
}
