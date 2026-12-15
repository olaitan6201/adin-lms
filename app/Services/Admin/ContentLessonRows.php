<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Weekly module rows for one offering, with the resource count and learner completion the register
 * table needs.
 */
final class ContentLessonRows
{
    public function __construct(private ContentReleaseState $release) {}

    /**
     * @param  array{update?: string, materials?: string}  $routes
     * @return list<array<string, mixed>>
     */
    public function rows(Offering $offering, array $routes = []): array
    {
        $learners = Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered)
            ->count();

        return Module::query()
            ->where('offering_id', $offering->id)
            ->with('updatedBy:id,full_name')
            ->addSelect([
                'resource_count' => LearningMaterial::selectRaw('count(*)')
                    ->whereColumn('module_id', 'modules.id'),
                'completed_count' => LessonProgress::selectRaw('count(*)')
                    ->whereColumn('module_id', 'modules.id')
                    ->whereNotNull('completed_at'),
                'quiz_count' => DB::table('module_quizzes')->selectRaw('count(*)')
                    ->whereColumn('module_id', 'modules.id'),
            ])
            ->orderBy('position')
            ->get()
            ->map(fn (Module $lesson): array => $this->row($lesson, $offering, $learners, $routes))
            ->all();
    }

    public function nextPosition(Offering $offering): int
    {
        return (int) Module::query()->where('offering_id', $offering->id)->max('position') + 1;
    }

    /**
     * @param  array{update?: string, materials?: string}  $routes
     * @return array<string, mixed>
     */
    private function row(Module $lesson, Offering $offering, int $learners, array $routes = []): array
    {
        return [
            'id' => $lesson->id,
            'order' => (int) $lesson->position,
            'title' => $lesson->title,
            'kind' => $this->release->kind($lesson),
            'activity' => $lesson->activity_type?->value,
            'duration' => $lesson->duration_minutes,
            'objectives' => $lesson->body,
            'items' => (int) $lesson->resource_count,
            'quizzes' => (int) $lesson->quiz_count,
            'completion' => $learners === 0 ? 0 : (int) round(100 * (int) $lesson->completed_count / $learners),
            'state' => $this->release->for($lesson)->value,
            'published' => ! $this->release->draft($lesson),
            'opensAt' => $this->local($lesson->opens_at),
            'closesAt' => $this->local($lesson->closes_at),
            // The desk posts the counter back so a co-teacher's stale save is refused, and shows whose
            // version currently stands so the person reading the register knows who last wrote the row.
            'revision' => (int) $lesson->revision,
            'lastEditedBy' => $lesson->updatedBy?->full_name,
            'update' => route($routes['update'] ?? 'admin.content.lessons.save', ['offering' => $offering->id, 'lesson' => $lesson->id], absolute: false),
            'materials' => route($routes['materials'] ?? 'admin.content.materials.store', ['offering' => $offering->id, 'lesson' => $lesson->id], absolute: false),
        ];
    }

    private function local(?CarbonImmutable $moment): ?string
    {
        return $moment?->timezone(config('app.timezone'))->format('Y-m-d\TH:i');
    }
}
