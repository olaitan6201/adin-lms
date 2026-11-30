<?php

namespace App\Http\Resources\Admin;

use App\Models\DomainModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class StructureRegisterResource extends JsonResource
{
    /**
     * The shared register folded into the desk's merged Programme card.
     *
     * Only the columns that card renders are served: a code, a title and the level
     * badges carried onto the department row of the same code. Specializations and
     * pathways reach the register through the CSV import desk, which reads and audits
     * them itself, so they are not carried on every structure page view.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = [
            'programmes' => ['id', 'code', 'name'],
            'levels' => ['id', 'label', 'academic_programme_id'],
        ];
        $props = [];
        foreach ($fields as $key => $allowed) {
            $props[$key] = $this->resource[$key]
                ->map(fn (DomainModel $model): array => Arr::only($model->attributesToArray(), $allowed))
                ->all();
        }

        return $props;
    }
}
