<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassroomAuditAction;
use App\Models\AuditLog;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;
use App\Policies\ClassroomRecordingPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    public function attach(User $actor, LearningMaterial $material, string $moduleId, string $name): void
    {
        DB::transaction(function () use ($actor, $material, $moduleId, $name): void {
            $current = LearningMaterial::with('module.offering')->lockForUpdate()->findOrFail($material->id);
            $offering = $current->module->offering;
            abort_unless($this->policy->update($actor, $offering), 403);
            $module = Module::whereKey($moduleId)->where('offering_id', $offering->id)->lockForUpdate()->first();
            if ($module === null) {
                throw ValidationException::withMessages(['moduleId' => 'Choose a module from this offering.']);
            }

            $before = $current->only(['module_id', 'title']);
            $current->forceFill(['module_id' => $module->id, 'title' => $name])->save();
            if (! $current->wasChanged(['module_id', 'title'])) {
                return;
            }
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($current),
                'action' => ClassroomAuditAction::RecordingAttached->value,
                'occurred_at' => now(),
                'details' => ['offering' => $offering->id, 'before' => $before, 'after' => $current->only(['module_id', 'title'])],
            ]);
        }, 3);
    }
}
