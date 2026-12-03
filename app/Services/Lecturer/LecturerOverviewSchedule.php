<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ClassStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LecturerOverviewSchedule
{
    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return array{
     *     upcoming: list<array<string, mixed>>,
     *     liveThisWeek: int,
     *     recordings: int
     * }
     */
    public function build(array $offeringIds, array $codes, array $enrolled): array
    {
        if ($offeringIds === []) {
            return ['upcoming' => [], 'liveThisWeek' => 0, 'recordings' => 0];
        }

        $items = $this->classes($offeringIds, $codes, $enrolled)
            ->concat($this->examinations($offeringIds, $codes, $enrolled))
            ->sortBy('sort')
            ->values();

        return [
            'upcoming' => $items->map(fn (array $item): array => [
                'id' => $item['id'],
                'startsAt' => $item['startsAt'],
                'startsAtIso' => $item['startsAtIso'],
                'title' => $item['title'],
                'meta' => $item['meta'],
                'href' => null,
            ])->all(),
            'liveThisWeek' => $this->liveThisWeek($offeringIds),
            'recordings' => $this->recordings($offeringIds),
        ];
    }

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return Collection<int, array<string, mixed>>
     */
    private function classes(array $offeringIds, array $codes, array $enrolled)
    {
        return DB::table('classes as cl')
            ->whereIn('cl.offering_id', $offeringIds)
            ->where('cl.status', ClassStatus::Scheduled->value)
            ->where('cl.ends_at', '>', now())
            ->where('cl.starts_at', '<=', now()->addDays(7))
            ->select('cl.id', 'cl.title', 'cl.starts_at', 'cl.ends_at', 'cl.offering_id')
            ->get()
            ->map(fn (object $row): array => $this->item(
                $row,
                $row->starts_at,
                $row->title,
                sprintf('%s · %d min · %d enrolled', $codes[$row->offering_id] ?? 'Course', $this->minutes($row->starts_at, $row->ends_at), $enrolled[$row->offering_id] ?? 0),
            ));
    }

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return Collection<int, array<string, mixed>>
     */
    private function examinations(array $offeringIds, array $codes, array $enrolled)
    {
        return DB::table('examinations as ex')
            ->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->whereIn('g.offering_id', $offeringIds)
            ->where('ex.opens_at', '>=', now())
            ->where('ex.opens_at', '<=', now()->addDays(7))
            ->select('ex.id', 'i.title', 'ex.opens_at as starts_at', 'ex.duration_seconds', 'g.offering_id')
            ->get()
            ->map(fn (object $row): array => $this->item(
                $row,
                $row->starts_at,
                $row->title,
                sprintf('%s · %d min · %d candidates', $codes[$row->offering_id] ?? 'Course', intdiv((int) $row->duration_seconds, 60), $enrolled[$row->offering_id] ?? 0),
            ));
    }

    private function item(object $row, string $startsAt, string $title, string $meta): array
    {
        $start = Carbon::parse($startsAt)->timezone(config('app.timezone'));

        return [
            'id' => $row->id,
            'startsAt' => $start->format('D j M, H:i'),
            'startsAtIso' => $start->toIso8601String(),
            'title' => $title,
            'meta' => $meta,
            'sort' => $start->getTimestamp(),
        ];
    }

    private function minutes(string $startsAt, string $endsAt): int
    {
        return (int) round(Carbon::parse($startsAt)->diffInMinutes(Carbon::parse($endsAt)));
    }

    /** @param list<string> $offeringIds */
    private function liveThisWeek(array $offeringIds): int
    {
        return DB::table('classes')
            ->whereIn('offering_id', $offeringIds)
            ->where('status', ClassStatus::Scheduled->value)
            ->whereBetween('starts_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->count();
    }

    /** @param list<string> $offeringIds */
    private function recordings(array $offeringIds): int
    {
        return DB::table('classes')
            ->whereIn('offering_id', $offeringIds)
            ->where('status', ClassStatus::Scheduled->value)
            ->whereNull('recording_material_id')
            ->where('ends_at', '<', now())
            ->count();
    }
}
