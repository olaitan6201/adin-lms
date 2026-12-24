<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Models\Grade;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Each registered enrolment's latest released result inside the named offerings, left as a query so every
 * lecturer panel can aggregate it its own way.
 *
 * Three reads used to carry their own copy of this walk, and each copy had quietly dropped two of the four
 * conditions the released-result gate holds: a result still awaiting moderation approval moved the mean and
 * the bands here while the learner's own record refused to show it. One owner, asked of the same gate.
 */
final class ReleasedResults
{
    /** @param  iterable<int, string>  $offeringIds */
    public static function in(iterable $offeringIds): Builder
    {
        $grades = Grade::releasedOn(
            DB::table('grades as g')
                ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
                ->whereIn('e.offering_id', collect($offeringIds))
                ->where('e.status', EnrolmentStatus::Registered),
            'g',
        );

        return $grades->whereNotExists(fn (Builder $later): Builder => Grade::releasedOn(
            $later->selectRaw('1')
                ->from('grades as later_grades')
                ->whereColumn('later_grades.enrolment_id', 'g.enrolment_id')
                ->whereColumn('later_grades.revision', '>', 'g.revision'),
            'later_grades',
        ));
    }
}
