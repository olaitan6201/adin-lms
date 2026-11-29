<?php

namespace App\Services\Admin;

use App\Enums\ContentAuditAction;
use App\Http\Requests\Admin\ContentAccessRequest;
use App\Http\Requests\Admin\ContentLessonRequest;
use App\Http\Requests\Admin\ContentResourceRequest;
use App\Models\AuditLog;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Services\Learning\LessonWriter;
use App\Services\Learning\RevisionWriter;
use Illuminate\Support\Facades\DB;

/**
 * Admin content library writes. Lessons and resource revisions are delegated to the existing
 * learning writers so the application keeps one versioning and upload path; this class adds the
 * offering scope check, the audit entry and the access window, which has no lecturer equivalent.
 * The audit row is written inside the same outer transaction as the delegated write.
 */
final class ContentDeskWrites
{
    public function __construct(
        private LessonWriter $lessons,
        private RevisionWriter $revisions,
    ) {}

    public function saveLesson(ContentLessonRequest $request, Offering $offering, ?Module $lesson): void
    {
        abort_if($lesson !== null && $lesson->offering_id !== $offering->id, 404);
        DB::transaction(function () use ($request, $offering, $lesson): void {
            $this->lessons->save($request, $offering, $lesson);
            $saved = $lesson ?? Module::query()
                ->where('offering_id', $offering->id)
                ->where('position', $request->integer('position'))
                ->firstOrFail();
            AuditLog::forceCreate([
                'actor_id' => $request->user()->id,
                'subject_key' => $saved->getTable().':'.$saved->id,
                'action' => ContentAuditAction::LessonSaved->value,
                'occurred_at' => now(),
                'details' => [
                    'offering' => $offering->id,
                    'title' => $saved->title,
                    'kind' => $saved->kind,
                    'position' => (int) $saved->position,
                ],
            ]);
        }, 3);
    }

    public function saveMaterial(
        ContentResourceRequest $request,
        Offering $offering,
        Module $lesson,
        ?LearningMaterial $material,
    ): void {
        abort_unless($lesson->offering_id === $offering->id, 404);
        abort_if($material !== null && $material->module_id !== $lesson->id, 404);
        DB::transaction(function () use ($request, $lesson, $material): void {
            $this->revisions->append($request, $lesson, $material);
            $written = $this->latestVersion($lesson, $request->user()->id);
            AuditLog::forceCreate([
                'actor_id' => $request->user()->id,
                'subject_key' => 'learning_materials:'.$written->material_id,
                'action' => ContentAuditAction::MaterialRevised->value,
                'occurred_at' => now(),
                'details' => [
                    'module' => $lesson->id,
                    'revision' => $written->revision,
                    'file' => $written->file_id,
                    'title' => $request->input('title'),
                ],
            ]);
        }, 3);
    }

    public function saveAccess(ContentAccessRequest $request, LearningMaterial $material): void
    {
        $before = [
            'download_allowed' => (bool) $material->download_allowed,
            'opens_at' => $material->opens_at?->toIso8601String(),
            'closes_at' => $material->closes_at?->toIso8601String(),
        ];
        DB::transaction(function () use ($request, $material, $before): void {
            $material
                ->forceFill([
                    'download_allowed' => $request->boolean('download_allowed'),
                    'opens_at' => $request->date('opens_at')?->utc(),
                    'closes_at' => $request->date('closes_at')?->utc(),
                ])
                ->save();
            AuditLog::forceCreate([
                'actor_id' => $request->user()->id,
                'subject_key' => $material->getTable().':'.$material->id,
                'action' => ContentAuditAction::AccessUpdated->value,
                'occurred_at' => now(),
                'details' => [
                    'before' => $before,
                    'after' => [
                        'download_allowed' => (bool) $material->download_allowed,
                        'opens_at' => $material->opens_at?->toIso8601String(),
                        'closes_at' => $material->closes_at?->toIso8601String(),
                    ],
                ],
            ]);
        }, 3);
    }

    /** The revision the writer just appended: material versions are UUIDv7 ordered by creation. */
    private function latestVersion(Module $lesson, string $actor): MaterialVersion
    {
        return MaterialVersion::query()
            ->whereHas('material', fn ($query) => $query->where('module_id', $lesson->id))
            ->where('created_by', $actor)
            ->orderByDesc('id')
            ->firstOrFail();
    }
}
