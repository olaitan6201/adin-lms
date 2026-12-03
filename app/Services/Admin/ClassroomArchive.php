<?php

namespace App\Services\Admin;

use App\Models\ClassSession;
use App\Models\MaterialVersion;
use App\Models\Module;
use Illuminate\Support\Collection;

final class ClassroomArchive
{
    /**
     * @param  Collection<int, ClassSession>  $sessions
     * @return list<array<string, mixed>>
     */
    public function read(Collection $sessions, bool $readContent, bool $writeContent): array
    {
        $recorded = $sessions->filter(fn (ClassSession $session): bool => $session->recordingMaterial !== null
            && $session->recordingMaterial->module->offering_id === $session->offering_id)
            ->unique('recording_material_id');
        $versions = $readContent ? MaterialVersion::query()
            ->whereIn('material_id', $recorded->pluck('recording_material_id'))
            ->where('revision', function ($query): void {
                $query->from('material_versions as latest')->selectRaw('max(latest.revision)')
                    ->whereColumn('latest.material_id', 'material_versions.material_id');
            })->get(['id', 'material_id', 'transcript'])->keyBy('material_id') : collect();
        $modules = $writeContent ? Module::whereIn('offering_id', $recorded->pluck('offering_id'))
            ->orderBy('position')->orderBy('id')->get(['id', 'offering_id', 'title'])->groupBy('offering_id') : collect();

        return $recorded->map(function (ClassSession $session) use ($versions, $modules, $readContent, $writeContent): array {
            $material = $session->recordingMaterial;

            return [
                'id' => $material->id,
                'title' => $material->title,
                'course' => $session->offering->curriculumCourse?->course?->code ?? $session->offering->external_offering_id,
                'date' => $session->starts_at->timezone(config('app.timezone'))->format('d M Y'),
                'length' => '—',
                'views' => '—',
                'transcript' => $versions->get($material->id)?->transcript,
                'resourceUrl' => $readContent ? route('admin.content', [
                    'offering' => $session->offering_id, 'tab' => 'resources', 'module' => $material->module_id, 'q' => $material->title,
                ], absolute: false) : null,
                'attachmentUrl' => $writeContent ? route('admin.classroom.recordings.attach', ['material' => $material->id], absolute: false) : null,
                'moduleId' => $material->module_id,
                'modules' => $modules->get($session->offering_id, collect())
                    ->map(fn (Module $module): array => $module->only(['id', 'title']))->values()->all(),
            ];
        })->values()->all();
    }
}
