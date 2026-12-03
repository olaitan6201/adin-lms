<?php

namespace App\Services\Learning;

use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClassSessionWriter
{
    /**
     * @param  array{title: string, starts_at: string, ends_at: string, meeting_url?: string|null, meeting_provider?: string|null, meeting_room?: string|null, recording_material_id?: string|null, status: string}  $data
     */
    public function save(Offering $offering, array $data, ?ClassSession $session = null): ClassSession
    {
        return DB::transaction(function () use ($offering, $data, $session): ClassSession {
            $current = $session === null ? new ClassSession : ClassSession::lockForUpdate()->findOrFail($session->id);
            abort_if($current->exists && $current->offering_id !== $offering->id, 404);

            if (
                ($data['recording_material_id'] ?? null) !== null
                && ! LearningMaterial::whereKey($data['recording_material_id'])
                    ->whereHas('module', fn ($module) => $module->where('offering_id', $offering->id))
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'recording_material_id' => 'Choose a resource from this offering.',
                ]);
            }

            $current->forceFill([
                ...$data,
                'starts_at' => CarbonImmutable::parse($data['starts_at'])->utc(),
                'ends_at' => CarbonImmutable::parse($data['ends_at'])->utc(),
                'offering_id' => $offering->id,
            ])->save();

            return $current;
        }, 3);
    }
}
