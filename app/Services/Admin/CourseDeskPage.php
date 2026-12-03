<?php

namespace App\Services\Admin;

use App\Enums\PermissionCode;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;

/**
 * Admin course desk payload: the catalogue record of one selected course, the lesson sequence and the
 * grading policy its offerings are marked against. The desk reads only; curriculum and revision edits
 * belong to the academic core register.
 */
final class CourseDeskPage
{
    public function __construct(
        private ScopedAuthority $authority,
        private CourseRecordRows $record,
        private CourseDeliveryRows $delivery,
        private CoursePolicyRows $policy,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $actor, ?Course $course): array
    {
        abort_unless(
            $this->authority->institutionAllows($actor, PermissionCode::CurriculumEdit)
                || $this->authority->institutionAllows($actor, PermissionCode::OfferingsManage),
            403,
        );

        if ($course === null) {
            return $this->blank();
        }

        $listings = $this->record->listings($course);
        $offerings = $this->delivery->offerings($listings);
        $ids = array_column($offerings, 'id');

        return [
            'course' => $this->record->record($course, $listings, $offerings),
            'structure' => $this->delivery->structure($ids, array_column($offerings, 'label', 'id')),
            'policy' => $this->policy->policy($ids),
            'routes' => $this->routes($actor, $listings->first(), array_column($offerings, 'id')[0] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return [
            'course' => null,
            'structure' => [],
            'policy' => null,
            'routes' => ['page' => $this->page(), 'courses' => $this->courses(), 'revision' => null, 'content' => null],
        ];
    }

    /** @return array{page: string, courses: string, revision: string|null, content: string|null} */
    private function routes(User $actor, ?CurriculumCourse $listing, ?string $offering): array
    {
        $core = $listing !== null && $actor->can('view-academic-core');

        return [
            'page' => $this->page(),
            'courses' => $this->courses(),
            'revision' => $core ? $this->core(['course' => (string) $listing->course_id]) : null,
            'content' => $offering === null
                ? null
                : route('admin.content', ['offering' => $offering], absolute: false),
        ];
    }

    /** @param  array<string, string>  $query */
    private function core(array $query): string
    {
        return route('admin.academic-core', $query, absolute: false);
    }

    private function page(): string
    {
        return route('admin.course', absolute: false);
    }

    private function courses(): string
    {
        return route('admin.course.courses', absolute: false);
    }
}
