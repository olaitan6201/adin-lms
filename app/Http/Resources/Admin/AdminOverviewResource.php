<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

final class AdminOverviewResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $overview = $this->resource;
        $examinations = $overview['examinations'];
        $approvals = $overview['approvals']
            ->map(fn (array $row): array => [
                'id' => $row['href'],
                'title' => $row['title'],
                'status' => $row['kind'],
                'level' => $row['level'],
                'requestedBy' => $row['requester'] ?? 'Not recorded',
                'waiting' => $this->waiting($row['at']),
                'href' => $row['href'],
            ])
            ->all();
        $examRecords = $overview['canManageExams']
            ? $examinations['exams']
                ->map(fn (object $exam): array => $this->exam($exam, $examinations['asOf']))
                ->all()
            : [];

        return [
            'description' => $overview['description'],
            'tiles' => $overview['tiles'],
            'enrolment' => $overview['enrolment'],
            'service' => $overview['service'],
            'approvals' => $approvals,
            'examinations' => [
                'available' => $overview['canManageExams'],
                'bank' => $examinations['bank'],
                'subtitle' => $examinations['subtitle'],
                'exams' => $examRecords,
            ],
            'delivery' => $overview['delivery'],
            'participation' => $overview['participation'],
            'activity' => $overview['activity'],
            'links' => $overview['links'],
        ];
    }

    private function waiting(?string $at): string
    {
        if ($at === null) {
            return 'Not recorded';
        }

        return str_replace(' ago', '', Carbon::parse($at)->diffForHumans(['parts' => 1]));
    }

    private function exam(object $row, Carbon $asOf): array
    {
        $opens = Carbon::parse($row->opens_at, 'UTC');
        $scheduled = $asOf->lt($opens);
        $boundary = $scheduled ? $opens : Carbon::parse($row->closes_at, 'UTC');
        $time = $boundary->utc()->format('j M Y, H:i');
        $timing = $scheduled ? "Opens {$time} UTC" : "Closes {$time} UTC";
        $candidates = "{$row->candidates} candidates";
        $meta = $row->external_offering_id
            ? "{$row->external_offering_id} · {$timing} · {$candidates}"
            : "{$timing} · {$candidates}";

        return [
            'id' => $row->id,
            'title' => $row->title,
            'meta' => $meta,
            'status' => $scheduled ? 'Scheduled' : 'Open',
        ];
    }
}
