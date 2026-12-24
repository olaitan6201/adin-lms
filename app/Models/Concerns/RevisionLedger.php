<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Reads a revision ledger the way a ledger is meant to be read: the database ranks each revision inside its group and
 * only the winners are hydrated.
 *
 * A ledger keeps every revision, so asking it for "the current row per group" by selecting the whole trail and
 * discarding all but the newest in PHP ships thousands of rows the caller throws away, and the row that wins still
 * depends on the order the trail came back in. Ranking with row_number in a subquery costs the same single read and
 * settles both.
 */
trait RevisionLedger
{
    /**
     * The newest revision of each group, ordered by the group so a walk over the result is repeatable.
     *
     * @param  list<string>  $groups  the columns that define one row's group
     * @param  (callable(QueryBuilder): void)|null  $scope  narrows the ledger to the rows the caller wants ranked
     */
    public function scopeNewestRevision(Builder $query, array $groups, ?callable $scope = null): Builder
    {
        $ranked = DB::table($query->getModel()->getTable())
            ->select('id')
            // Named `newest`, not `rank`: RANK is reserved on MySQL, so a projection called rank is a 1064 there
            // while SQLite — where the suite runs — accepts it.
            ->selectRaw('row_number() over (partition by '.implode(', ', $groups).' order by revision desc, id desc) as newest');

        if ($scope !== null) {
            $scope($ranked);
        }

        return $query
            ->whereIn('id', fn (QueryBuilder $crown): mixed => $crown->select('crown.id')
                ->fromSub($ranked, 'crown')
                ->where('crown.newest', 1))
            ->orderBy($groups[0]);
    }
}
