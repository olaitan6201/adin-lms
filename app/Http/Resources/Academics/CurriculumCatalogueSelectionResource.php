<?php

namespace App\Http\Resources\Academics;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Services\Academics\CurriculumDraftEditing;
use App\Services\Academics\CurriculumFork;
use App\Services\Academics\OutcomeStatementEditing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Curriculum */
final class CurriculumCatalogueSelectionResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, programme_id: string|null, version: int, status: string,
     *     framework_revision: string|null, approved_by: string|null, approved_at: string|null,
     *     actions: array{review: string|null, approve: string|null},
     *     authoring: array{
     *         entries: string|null, programmeOutcomes: string|null, mappings: string|null,
     *         courseOptions: string|null, fork: string|null
     *     },
     *     detail: string|null,
     *     academic_pathway_id: string|null, academic_programme_id: string|null,
     *     pathway: array{programme: string, specialization: string}|null
     * }
     */
    public function toArray(Request $request): array
    {
        $pathway = $this->academicPathway;

        return [
            'id' => $this->id,
            'programme_id' => $this->programme_id,
            'version' => $this->version,
            'status' => $this->status->value,
            'framework_revision' => $this->framework_revision,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toJSON(),
            'actions' => [
                'review' => $this->status === CurriculumStatus::Draft && $request->user()->can('edit-academic-core')
                    ? route('academics.curriculum.decision', [$this->id, 'review'], false) : null,
                'approve' => $this->status === CurriculumStatus::Reviewed && $request->user()->can('approve-academic-core')
                    ? route('academics.curriculum.decision', [$this->id, 'approve'], false) : null,
            ],
            'authoring' => $this->authoring($request),
            'detail' => $pathway === null ? null
                : route('admin.academic-core', ['section' => 'versions', 'version' => $this->id], false),
            'academic_pathway_id' => $this->academic_pathway_id,
            'academic_programme_id' => $this->academic_programme_id,
            'pathway' => $pathway === null ? null : [
                'programme' => $pathway->programme->name,
                'specialization' => $pathway->specialization->name,
            ],
        ];
    }

    /**
     * The authoring doors the desk may attempt, each one the same named route the middleware guards.
     *
     * Unlike `actions`, these are not withheld while the version has left Draft: the Draft-only rule belongs to
     * {@see CurriculumDraftEditing} and {@see OutcomeStatementEditing},
     * and the desk has to be able to answer a write on an approved version with the refusal that door states.
     * `fork` is the way back — {@see CurriculumFork} takes an approved version onward as a
     * new draft, and refuses every other source itself.
     *
     * @return array{entries: string|null, programmeOutcomes: string|null, mappings: string|null,
     *               courseOptions: string|null, fork: string|null}
     */
    private function authoring(Request $request): array
    {
        $editor = $request->user()->can('edit-academic-core');

        return [
            'entries' => $editor
                ? route('academics.curriculum.entries.store', ['version' => $this->id], false) : null,
            'programmeOutcomes' => $editor
                ? route('academics.curriculum.outcomes.programme.store', ['version' => $this->id], false) : null,
            'mappings' => $request->user()->can('map-outcomes')
                ? route('academics.curriculum.outcome-mappings.store', ['version' => $this->id], false) : null,
            'courseOptions' => $editor ? route('admin.course.options', [], false) : null,
            'fork' => $editor ? route('academics.curriculum.fork', ['version' => $this->id], false) : null,
        ];
    }
}
