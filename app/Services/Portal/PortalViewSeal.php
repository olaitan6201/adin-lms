<?php

namespace App\Services\Portal;

use Illuminate\Database\Query\Builder;

/**
 * The three numbers a published view owes a walk before it begins: what it holds, what a walk can resume
 * past, and the highest replay counter in it.
 *
 * They answer one statement, because a seal that reads its counts twice can have them disagree for a reason
 * that has nothing to do with the walk — a publisher committing between the count of the whole view and the
 * count of its resumable part files a gap the load never crossed. {@see PortalSnapshot} says what the pair of
 * seals that measurement feeds can and cannot prove.
 *
 * The query arrives built rather than named: only {@see PortalReader} may say which table a read targets, and
 * a caller that could hand this class a view name could also hand it a table the contract never published.
 */
final class PortalViewSeal
{
    /**
     * @param  string  $name  the published view being sealed, taken from the contract and never from a caller
     * @param  Builder  $view  a contract-bound query for that view, fresh so the seal shares no builder with
     *                         the walk it precedes
     */
    public static function measure(string $name, Builder $view): PortalSnapshot
    {
        $seal = $view->selectRaw(implode(', ', [
            'count(*) as published',
            'count(case when '.PortalKeyset::resumeTest($view, $name).' then 1 end) as orderable',
            'max('.PortalViewContract::TAIL[0].') as revision',
        ]))->first();

        return new PortalSnapshot(
            $name,
            (int) ($seal->published ?? 0),
            (int) ($seal->orderable ?? 0),
            (int) ($seal->revision ?? 0),
        );
    }
}
