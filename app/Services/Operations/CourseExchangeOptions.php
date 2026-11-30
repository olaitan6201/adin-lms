<?php

namespace App\Services\Operations;

use App\Models\Offering;
use App\Services\Lookups\LikeSearch;
use App\Services\Lookups\OfferingLabels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Scoped search results for the course exchange desk. The submitted reference is the offering
 * identifier bound by the transfer routes, so only human labels leave the server.
 */
final class CourseExchangeOptions
{
    private const LIMIT = 20;

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function offerings(string $query): array
    {
        return Offering::query()
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'external_offering_id', $query);
                $builder->orWhereHas(
                    'curriculumCourse',
                    fn (Builder $course) => LikeSearch::contains($course, 'title', $query),
                );
                $builder->orWhereHas(
                    'curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with(['curriculumCourse.course:id,code', 'curriculumCourse:id,title,course_id', 'semester:id,session_id,position'])
            ->with('semester.session:id,label')
            ->orderBy('external_offering_id')
            ->limit(self::LIMIT)
            ->get(['id', 'external_offering_id', 'status', 'section', 'curriculum_course_id', 'semester_id'])
            ->map(fn (Offering $offering): array => [
                'value' => $offering->id,
                'label' => OfferingLabels::label($offering),
                'description' => $this->describe($offering),
            ])
            ->all();
    }

    private function describe(Offering $offering): ?string
    {
        return trim(implode(' · ', array_filter([
            OfferingLabels::description($offering),
            $offering->external_offering_id,
            Str::headline($offering->status->value),
        ])), ' ·') ?: null;
    }
}
