<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\LessonKind;
use App\Enums\OfferingDeliveryMode;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Models\Offering;
use App\Services\Lookups\OfferingLabels;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * The delivery half of a course record: the offerings that teach it and the lesson sequence
 * published through those offerings. The grading policy those offerings carry reads from CoursePolicyRows.
 */
final class CourseDeliveryRows
{
    /**
     * @param  Collection<int, CurriculumCourse>  $listings
     * @return list<array<string, mixed>>
     */
    public function offerings(Collection $listings): array
    {
        $rows = Offering::query()
            ->whereIn('curriculum_course_id', $listings->modelKeys())
            ->with(['semester.session:id,label', 'curriculumCourse.course:id,code'])
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->get(['id', 'external_offering_id', 'curriculum_course_id', 'semester_id', 'section', 'status', 'delivery_mode']);
        $lecturers = $this->lecturers($rows->modelKeys());
        $learners = $this->learners($rows->modelKeys());

        return $rows
            ->map(fn (Offering $offering): array => [
                'id' => $offering->id,
                'label' => $offering->external_offering_id ?? OfferingLabels::label($offering),
                'context' => OfferingLabels::context($offering),
                'listing' => $offering->curriculumCourse?->title,
                'mode' => OfferingDeliveryMode::tryFrom((string) $offering->delivery_mode)?->value,
                'state' => $offering->status?->value,
                'lecturers' => $lecturers[$offering->id] ?? [],
                'learners' => $learners[$offering->id] ?? 0,
            ])
            ->all();
    }

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $labels
     * @return list<array<string, mixed>>
     */
    public function structure(array $offeringIds, array $labels): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $modules = Module::query()
            ->whereIn('offering_id', $offeringIds)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'offering_id', 'position', 'title', 'kind']);
        $materials = LearningMaterial::query()
            ->whereIn('module_id', $modules->modelKeys())
            ->get(['id', 'module_id'])
            ->countBy('module_id');

        return $modules
            ->map(fn (Module $module): array => [
                'id' => $module->id,
                'offering' => $labels[$module->offering_id] ?? '—',
                'position' => (int) $module->position,
                'title' => $module->title,
                'kind' => $this->kind($module->kind),
                'state' => $this->state($module->kind),
                'materials' => (int) ($materials[$module->id] ?? 0),
            ])
            ->all();
    }

    /** @return array<string, list<string>> */
    private function lecturers(array $offeringIds): array
    {
        if ($offeringIds === []) {
            return [];
        }

        return DB::table('teaching_allocations')
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('teaching_allocations.offering_id', $offeringIds)
            ->orderBy('users.full_name')
            ->orderBy('teaching_allocations.id')
            ->get(['teaching_allocations.offering_id', 'users.full_name'])
            ->groupBy('offering_id')
            ->map(fn (SupportCollection $rows): array => $rows->pluck('full_name')->unique()->values()->all())
            ->all();
    }

    /** @return array<string, int> */
    private function learners(array $offeringIds): array
    {
        if ($offeringIds === []) {
            return [];
        }

        return Enrolment::query()
            ->whereIn('offering_id', $offeringIds)
            ->where('status', EnrolmentStatus::Registered->value)
            ->get(['id', 'offering_id'])
            ->countBy('offering_id')
            ->all();
    }

    private function kind(?string $stored): string
    {
        return str((string) $stored)->after(LessonKind::DRAFT_PREFIX)->toString();
    }

    private function state(?string $stored): string
    {
        return str_starts_with((string) $stored, LessonKind::DRAFT_PREFIX) ? 'draft' : 'published';
    }
}
