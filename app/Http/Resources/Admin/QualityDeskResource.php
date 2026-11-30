<?php

namespace App\Http\Resources\Admin;

use App\Models\QualityRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The QA desk payload: the catalogue counts the desk has always published plus the persisted
 * compliance run, its evidence rows, the findings derived from them and the review queue.
 * The flash carries the outcome the desk just wrote, so the reviewer reads the recorded run
 * sequence rather than a message the browser composed before the server answered.
 */
final class QualityDeskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $desk = $this->resource;

        return [
            'catalogueHref' => $desk['catalogueHref'],
            'approvedCount' => $desk['approvedCount'],
            'reviewedCount' => $desk['reviewedCount'],
            'evidence' => $desk['evidence'],
            'run' => $this->run($desk['run']),
            'summary' => $desk['summary'],
            'checks' => $desk['checks'],
            'findings' => $desk['findings'],
            'queue' => $desk['queue'],
            'actions' => $desk['actions'],
            'flash' => $request->session()->get('status'),
        ];
    }

    /** @return array<string, mixed>|null */
    private function run(?QualityRun $run): ?array
    {
        if ($run === null) {
            return null;
        }

        return [
            'id' => $run->id,
            'sequence' => $run->sequence,
            'scope' => $run->scope,
            'state' => $run->state->value,
            'completedAt' => $run->completed_at?->format('d M Y, H:i'),
        ];
    }
}
