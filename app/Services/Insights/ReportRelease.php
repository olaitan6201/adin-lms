<?php

namespace App\Services\Insights;

use App\Models\Grade;
use App\Services\Learning\TimedRelease;
use Illuminate\Database\Query\Builder;

/**
 * The release rules as the reports ask them of an already-joined query. The material window belongs to
 * TimedRelease and the released-result gate to Grade::releasedOn; what lives here is only how each report
 * names the table it joined, so a gate is stated once and every read that omits an alias fails loudly.
 */
final class ReportRelease
{
    public static function lesson(Builder $query): Builder
    {
        return TimedRelease::lesson($query, 'm');
    }

    public static function material(Builder $query): Builder
    {
        return TimedRelease::material(self::lesson($query), 'resource');
    }

    public static function score(Builder $query): Builder
    {
        return $query->where('sc.released_at', '<=', now());
    }

    public static function grade(Builder $query): Builder
    {
        return Grade::releasedOn($query, 'g');
    }
}
