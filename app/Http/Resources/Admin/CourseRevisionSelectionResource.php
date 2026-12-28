<?php

namespace App\Http\Resources\Admin;

use App\Enums\CurriculumStatus;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseRevisionSelectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $revision = $this->resource;

        return [
            'id' => $revision->id,
            'number' => $revision->revision_number,
            'title' => $revision->title,
            'description' => $revision->description,
            'units' => (string) BigDecimal::of($revision->standard_units)->strippedOfTrailingZeros(),
            'learning_outcomes' => collect(explode("\n", (string) $revision->learning_outcomes))
                ->map(fn (string $line): string => trim($line))->filter()->values()->all(),
            'status' => $revision->status->value,
            'approved_by' => $revision->approvedBy?->full_name,
            'approved' => $revision->approved_at?->format('d M Y'),
            'actions' => [
                'review' => $revision->status === CurriculumStatus::Draft && $request->user()->can('edit-academic-core')
                    ? route('admin.academic-core.revisions.decision', [$revision, 'review'], false) : null,
                'approve' => $revision->status === CurriculumStatus::Reviewed && $request->user()->can('approve-academic-core')
                    ? route('admin.academic-core.revisions.decision', [$revision, 'approve'], false) : null,
            ],
        ];
    }
}
