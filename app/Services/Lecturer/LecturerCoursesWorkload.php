<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ClassStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LecturerCoursesWorkload
{
    public function __construct(private readonly LecturerOverviewMarking $marking) {}

    /**
     * @param  list<string>  $offeringIds
     * @return list<array{label: string, value: string}>
     */
    public function build(array $offeringIds, int $studentsTotal): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $scripts = $this->marking->awaitingCount($offeringIds);

        return [
            ['label' => 'Scheduled classes', 'value' => $this->hours($offeringIds)],
            ['label' => 'Scripts to mark', 'value' => $scripts.' '.Str::plural('script', $scripts)],
            ['label' => 'Examination sittings', 'value' => (string) $this->sittings($offeringIds)],
            ['label' => 'Students supervised', 'value' => (string) $studentsTotal],
        ];
    }

    /** @param list<string> $offeringIds */
    private function hours(array $offeringIds): string
    {
        $window = $this->semesterWindow($offeringIds);
        $query = DB::table('classes')
            ->whereIn('offering_id', $offeringIds)
            ->where('status', '!=', ClassStatus::Cancelled->value);
        if ($window !== null) {
            $query->where('starts_at', '>=', $window['starts'])->where('starts_at', '<=', $window['ends']);
        }

        $minutes = $query->get(['starts_at', 'ends_at'])
            ->sum(fn (object $class): float => Carbon::parse($class->starts_at)->diffInMinutes(Carbon::parse($class->ends_at)));
        $hours = (int) round($minutes / 60);

        return $hours.' '.Str::plural('hour', $hours);
    }

    /**
     * The single term shared by the listed offerings, so contact hours are counted
     * for the semester the page describes; mixed or missing terms keep every session.
     *
     * @param  list<string>  $offeringIds
     * @return ?array{starts: string, ends: string}
     */
    private function semesterWindow(array $offeringIds): ?array
    {
        $semesterIds = DB::table('offerings')
            ->whereIn('id', $offeringIds)
            ->select('semester_id')
            ->distinct()
            ->pluck('semester_id');
        if ($semesterIds->count() !== 1 || $semesterIds->first() === null) {
            return null;
        }

        $term = DB::table('semesters')->where('id', $semesterIds->first())->first(['starts_on', 'ends_on']);
        if ($term === null) {
            return null;
        }

        return [
            'starts' => Carbon::parse($term->starts_on)->startOfDay()->toDateTimeString(),
            'ends' => Carbon::parse($term->ends_on)->endOfDay()->toDateTimeString(),
        ];
    }

    /** @param list<string> $offeringIds */
    private function sittings(array $offeringIds): int
    {
        return DB::table('examinations as ex')
            ->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->whereIn('g.offering_id', $offeringIds)
            ->count();
    }
}
