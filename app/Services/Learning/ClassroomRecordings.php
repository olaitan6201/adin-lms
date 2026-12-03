<?php

namespace App\Services\Learning;

use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Models\User;
use App\Policies\ClassroomRecordingPolicy;

final class ClassroomRecordings
{
    public function __construct(private ClassroomRecordingPolicy $policy) {}

    /** @return list<array{value: string, label: string}> */
    public function options(User $actor, Offering $offering, string $query): array
    {
        abort_unless($this->policy->update($actor, $offering), 403);
        if (mb_strlen($query) < 2) {
            return [];
        }

        return LearningMaterial::query()
            ->whereHas('module', fn ($modules) => $modules->where('offering_id', $offering->id))
            ->where('title', 'like', '%'.addcslashes($query, '%_\\').'%')
            ->orderBy('title')->orderBy('id')->limit(20)->get(['id', 'title'])
            ->map(fn (LearningMaterial $material): array => ['value' => $material->id, 'label' => $material->title])
            ->all();
    }
}
