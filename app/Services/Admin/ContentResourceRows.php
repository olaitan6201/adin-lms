<?php

namespace App\Services\Admin;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Offering;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Resource register rows and the version drawer payload for one offering.
 */
final class ContentResourceRows
{
    public function __construct(private ContentReleaseState $release) {}

    /**
     * @param  array{detail?: string}  $routes
     * @return list<array<string, mixed>>
     */
    public function rows(Offering $offering, array $routes = []): array
    {
        $materials = $this->materials($offering);
        $versions = $this->versions($materials->pluck('id')->all());

        return $materials->map(function (LearningMaterial $material) use ($offering, $versions, $routes): array {
            $latest = $versions->get($material->id, collect())->first();

            return [
                'id' => $material->id,
                'title' => $material->title,
                'lesson' => $material->module->title,
                'module' => $material->module_id,
                'type' => $this->type($latest),
                'size' => $latest?->file ? Number::fileSize((int) $latest->file->size_bytes) : null,
                'updated' => $latest?->created_at->timezone(config('app.timezone'))->format('d M Y'),
                'version' => $latest === null ? null : 'v'.$latest->revision,
                'revisions' => $versions->get($material->id, collect())->count(),
                'state' => $this->release->for($material)->value,
                'detail' => isset($routes['detail'])
                    ? route($routes['detail'], ['offering' => $offering->id, 'material' => $material->id], absolute: false)
                    : route('admin.content.resources.show', ['material' => $material->id], absolute: false),
            ];
        })->all();
    }

    /**
     * @param  array{download?: string, update?: string, revision?: string, restore?: string}  $routes
     * @return array<string, mixed>
     */
    public function detail(LearningMaterial $material, array $routes = []): array
    {
        $material->loadMissing('module:id,title,offering_id');
        $versions = $this->versions([$material->id])->get($material->id, collect());
        $latest = $versions->first();

        return [
            'id' => $material->id,
            'title' => $material->title,
            'lesson' => $material->module->title,
            'type' => $this->type($latest),
            'state' => $this->release->for($material)->value,
            'access' => [
                'downloadAllowed' => (bool) $material->download_allowed,
                'opensAt' => $this->local($material->opens_at),
                'closesAt' => $this->local($material->closes_at),
            ],
            'current' => $latest === null ? null : [
                'body' => $latest->body,
                'externalUrl' => $latest->external_url,
            ],
            'revisions' => $versions->map(fn (MaterialVersion $version): array => [
                'revision' => $version->revision,
                'date' => $version->created_at->timezone(config('app.timezone'))->format('d M Y'),
                'author' => $version->createdBy?->full_name ?? 'Author without a profile',
                'size' => $version->file ? Number::fileSize((int) $version->file->size_bytes) : null,
                'link' => $version->file_id ? route($routes['download'] ?? 'admin.content.files.download', [
                    'offering' => $material->module->offering_id,
                    'version' => $version->id,
                ], absolute: false) : null,
                'caption' => $version->caption_file_id !== null,
                'transcript' => $version->transcript !== null,
                'external' => $version->external_url !== null,
                'restore' => isset($routes['restore']) && $version->revision !== $latest?->revision ? route($routes['restore'], [
                    'offering' => $material->module->offering_id,
                    'lesson' => $material->module_id,
                    'material' => $material->id,
                    'version' => $version->id,
                ], absolute: false) : null,
            ])->all(),
            'update' => route($routes['update'] ?? 'admin.content.materials.update', [
                'offering' => $material->module->offering_id,
                'material' => $material->id,
            ], absolute: false),
            'revision' => isset($routes['revision']) ? route($routes['revision'], [
                'offering' => $material->module->offering_id,
                'lesson' => $material->module_id,
                'material' => $material->id,
            ], absolute: false) : null,
        ];
    }

    /** @return Collection<string, Collection<int, MaterialVersion>> */
    private function versions(array $materialIds): Collection
    {
        return MaterialVersion::query()
            ->with(['file:id,filename,media_type,size_bytes', 'createdBy:id,full_name'])
            ->whereIn('material_id', $materialIds)
            ->orderByDesc('revision')
            ->get()
            ->groupBy('material_id');
    }

    private function materials(Offering $offering): Collection
    {
        return LearningMaterial::query()
            ->join('modules', 'modules.id', '=', 'learning_materials.module_id')
            ->where('modules.offering_id', $offering->id)
            ->orderBy('modules.position')
            ->orderBy('learning_materials.title')
            ->with('module:id,title,position')
            ->get(['learning_materials.*']);
    }

    private function type(?MaterialVersion $version): string
    {
        $filename = (string) $version?->file?->filename;
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        return match (true) {
            $extension !== '' => strtoupper($extension),
            $filename !== '' => 'File',
            $version?->external_url !== null => 'Link',
            default => 'Text',
        };
    }

    private function local(?CarbonImmutable $moment): ?string
    {
        return $moment?->timezone(config('app.timezone'))->format('Y-m-d\TH:i');
    }
}
