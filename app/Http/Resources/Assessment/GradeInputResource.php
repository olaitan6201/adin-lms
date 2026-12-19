<?php

namespace App\Http\Resources\Assessment;

use App\Models\GradeInput;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\PercentPoints;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GradeInput */
class GradeInputResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'item' => $this->definition?->title ?? $this->score->item->title,
            'score_revision' => $this->score->revision,
            'points' => DeskPoints::show((string) $this->score->points),
            'maximum' => DeskPoints::show((string) $this->maximum_score),
            'weight' => PercentPoints::shown((string) $this->applied_weight),
        ];
    }
}
