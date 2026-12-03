<?php

namespace App\Services\Lecturer;

use App\Models\ClassSession;
use Illuminate\Support\Collection;

/**
 * Class sessions whose recording material belongs to the same offering, newest first.
 */
final class ClassroomRecordings
{
    /**
     * @param  Collection<int, ClassSession>  $sessions
     * @param  array<string, string>  $codes
     * @return list<array<string, mixed>>
     */
    public function build(Collection $sessions, array $codes): array
    {
        return $sessions
            ->filter(fn (ClassSession $session): bool => $session->recordingMaterial !== null
                && $session->recordingMaterial->module?->offering_id === $session->offering_id)
            ->unique('recording_material_id')
            ->sortByDesc('starts_at')
            ->map(fn (ClassSession $session): array => [
                'id' => $session->recordingMaterial->id,
                'title' => $session->recordingMaterial->title,
                'code' => $codes[$session->offering_id] ?? $session->offering_id,
                'module' => $session->recordingMaterial->module->title,
                'date' => $session->starts_at->timezone(config('app.timezone'))->format('d M Y'),
            ])
            ->values()
            ->all();
    }
}
