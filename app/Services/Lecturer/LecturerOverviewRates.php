<?php

namespace App\Services\Lecturer;

use Illuminate\Support\Facades\DB;

final class LecturerOverviewRates
{
    private const SUBMISSION_COLOR = '#10B981';

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @param  array<string, int>  $enrolled
     * @return list<array{id: string, label: string, value: int, color: string}>
     */
    public function build(array $offeringIds, array $codes, array $enrolled): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $assignments = DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->whereIn('g.offering_id', $offeringIds)
            ->selectRaw('g.offering_id, COUNT(*) as total')
            ->groupBy('g.offering_id')
            ->pluck('total', 'offering_id');
        $submissions = DB::table('submissions as s')
            ->join('assignments as a', 'a.id', '=', 's.assignment_id')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->join('submission_versions as v', 'v.submission_id', '=', 's.id')
            ->whereIn('g.offering_id', $offeringIds)
            ->selectRaw('g.offering_id, COUNT(DISTINCT s.id) as total')
            ->groupBy('g.offering_id')
            ->pluck('total', 'offering_id');
        $rates = [];

        foreach ($offeringIds as $id) {
            $registered = (int) ($enrolled[$id] ?? 0);
            if ((int) ($assignments[$id] ?? 0) === 0 || $registered === 0) {
                continue;
            }

            $rates[] = [
                'id' => $id,
                'label' => ($codes[$id] ?? 'Course').' · Submission rate',
                'value' => (int) min(100, round(100 * (int) ($submissions[$id] ?? 0) / $registered)),
                'color' => self::SUBMISSION_COLOR,
            ];
        }

        return $rates;
    }
}
