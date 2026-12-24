<?php

namespace App\Services\Learning;

use App\Enums\Learning\LessonKind;
use App\Models\LearningMaterial;
use App\Models\Module;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The release rule for course material, in the two forms it is asked in: over a row set, and over a
 * record already loaded. A lesson is released once it is published and its door is open, and material
 * inside it is released when it carries no audience restriction and its own door is open.
 *
 * A closed window is `opens_at <= now < closes_at`, with either edge absent meaning that side is open.
 * The instant is read once per call so a set tested twice in the same statement cannot straddle it.
 */
final class TimedRelease
{
    /**
     * The lesson door: published kind, and open now.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function lesson(Builder $query, ?string $alias = null): Builder
    {
        $alias ??= 'modules';
        $query->where($alias.'.kind', 'not like', LessonKind::DRAFT_PREFIX.'%');

        return self::open($query, $alias);
    }

    /**
     * The material door: unrestricted, and open now. The lesson it sits in is a separate test, since
     * the reader may already carry the lesson under another name.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function material(Builder $query, ?string $alias = null): Builder
    {
        $alias ??= 'learning_materials';

        // An empty restriction list releases the material in PHP but does not read as SQL NULL, and nothing
        // writes a restriction, so the two forms agree on every row the register holds.
        $query->whereNull($alias.'.restrictions');

        return self::open($query, $alias);
    }

    /**
     * The same door asked of a loaded record. A material with no restriction rows set is released, and a
     * lesson carries its draft state inside its kind.
     */
    public static function holds(Module|LearningMaterial $item): bool
    {
        if ($item instanceof Module && LessonKind::isDraft($item->kind)) {
            return false;
        }

        if ($item instanceof LearningMaterial && $item->restrictions) {
            return false;
        }

        $now = CarbonImmutable::now();

        return (! $item->opens_at || $item->opens_at->lte($now)) && (! $item->closes_at || $item->closes_at->gt($now));
    }

    private static function open(Builder $query, string $alias): Builder
    {
        $now = CarbonImmutable::now();

        $query->where(fn (Builder $edge) => $edge->whereNull("$alias.opens_at")->orWhere("$alias.opens_at", '<=', $now));
        $query->where(fn (Builder $edge) => $edge->whereNull("$alias.closes_at")->orWhere("$alias.closes_at", '>', $now));

        return $query;
    }
}
