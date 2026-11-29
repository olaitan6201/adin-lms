<?php

namespace App\Services\Lookups;

use App\Enums\Learning\LessonKind;
use App\Models\Module;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;

/**
 * Server-backed options for content library references: the lessons that can receive a resource.
 */
final class ContentOptions
{
    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function lessons(Offering $offering, string $query): array
    {
        return Module::query()
            ->where('offering_id', $offering->id)
            ->where(fn (Builder $builder) => LikeSearch::contains($builder, 'title', $query))
            ->orderBy('position')
            ->limit(20)
            ->get(['id', 'title', 'position', 'kind'])
            ->map(fn (Module $lesson): array => [
                'value' => $lesson->id,
                'label' => $lesson->title,
                'description' => $this->describe($lesson),
            ])
            ->all();
    }

    private function describe(Module $lesson): string
    {
        $draft = str_starts_with((string) $lesson->kind, LessonKind::DRAFT_PREFIX);
        $kind = str((string) $lesson->kind)->after(LessonKind::DRAFT_PREFIX)->toString();

        return trim("Order {$lesson->position} · {$kind}".($draft ? ' · draft' : ''), ' ·');
    }
}
