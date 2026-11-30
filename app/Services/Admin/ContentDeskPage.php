<?php

namespace App\Services\Admin;

use App\Enums\Learning\LessonKind;
use App\Enums\OfferingDeliveryMode;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Services\Lookups\OfferingLabels;

/**
 * Content library desk payload for one offering: the weekly lesson register, the resource register,
 * the authoring checklist and the route map the desk posts to.
 */
final class ContentDeskPage
{
    public function __construct(
        private ContentLessonRows $lessons,
        private ContentResourceRows $resources,
        private ContentAuthoringChecks $checks,
    ) {}

    /** @return array<string, mixed> */
    public function read(?Offering $offering): array
    {
        $lessons = $offering === null ? [] : $this->lessons->rows($offering);
        $resources = $offering === null ? [] : $this->resources->rows($offering);
        $lessonStates = array_column($lessons, 'state');
        $resourceStates = array_column($resources, 'state');
        $drafts = count(array_filter($lessonStates, fn (string $state): bool => $state === 'draft'));
        $withdrawn = count(array_filter($resourceStates, fn (string $state): bool => $state === 'restricted'));

        return [
            'offering' => $offering === null ? null : $this->summary($offering),
            'modules' => $lessons,
            'resources' => $resources,
            'checks' => $this->checks->rows($lessons, $resources),
            'counts' => [
                'lessons' => count($lessons),
                'published' => count($lessons) - $drafts,
                'drafts' => $drafts,
                'resources' => count($resources),
                'revisions' => array_sum(array_column($resources, 'revisions')),
                'withdrawn' => $withdrawn,
            ],
            'defaults' => [
                'position' => $offering === null ? 1 : $this->lessons->nextPosition($offering),
                'kinds' => array_map(fn (LessonKind $kind): string => $kind->value, LessonKind::cases()),
            ],
            'routes' => [
                'page' => route('admin.content', absolute: false),
                'offerings' => route('admin.content.offerings', absolute: false),
                'lessons' => $offering === null
                    ? null
                    : route('admin.content.lessons', ['offering' => $offering->id], absolute: false),
                'addLesson' => $offering === null
                    ? null
                    : route('admin.content.lessons.save', ['offering' => $offering->id], absolute: false),
                'allowList' => route('admin.content.upload', absolute: false),
            ],
            'content_receipt' => session('content_receipt'),
        ];
    }

    /** @return array<string, mixed> */
    private function summary(Offering $offering): array
    {
        $offering->loadMissing([
            'curriculumCourse.course:id,code',
            'curriculumCourse:id,title,course_id',
            'semester:id,session_id,position',
            'semester.session:id,label',
        ]);

        return [
            'id' => $offering->id,
            'reference' => $offering->external_offering_id,
            'title' => OfferingLabels::label($offering),
            'context' => OfferingLabels::context($offering),
            'delivery' => OfferingDeliveryMode::tryFrom((string) $offering->delivery_mode)?->value,
            'lecturers' => $this->lecturers($offering),
        ];
    }

    /** @return list<string> */
    private function lecturers(Offering $offering): array
    {
        return TeachingAllocation::query()
            ->with('lecturer:id,staff_number')
            ->where('offering_id', $offering->id)
            ->get()
            ->map(fn (TeachingAllocation $allocation): ?string => $allocation->lecturer?->staff_number)
            ->filter()
            ->values()
            ->all();
    }
}
