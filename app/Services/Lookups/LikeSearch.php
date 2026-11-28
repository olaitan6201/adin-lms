<?php

namespace App\Services\Lookups;

use Illuminate\Database\Eloquent\Builder;

final class LikeSearch
{
    public static function contains(Builder $builder, string $column, string $query, bool $or = false): void
    {
        $wrapped = $builder->getQuery()->getGrammar()->wrap($column);
        $sql = "lower({$wrapped}) like lower(?) escape '!'";
        $pattern = '%'.self::term($query).'%';

        if ($or) {
            $builder->orWhereRaw($sql, [$pattern]);

            return;
        }

        $builder->whereRaw($sql, [$pattern]);
    }

    private static function term(string $query): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query);
    }
}
