<?php

namespace App\Services\Portal;

use Generator;
use Illuminate\Database\Query\Builder;

/**
 * The traversal a published view is read through: pages that resume from the last row actually reached,
 * rather than a window counted past however many rows happened to sit in front of them.
 *
 * A publisher that writes mid-load moves a counted window under the reader, so one row is read twice and
 * another is passed over with nothing in the receipt to say which. {@see PortalKeyset} carries the order and
 * the continuation condition this walk depends on; this class carries only the loop that keeps taking pages
 * until one comes back empty.
 */
final class PortalViewWalk
{
    /**
     * @param  callable(): Builder  $view  builds a contract-bound query for the view, called once per page so
     *                                     no page inherits another page's filters
     * @return Generator<int, list<PortalRow>>
     */
    public static function pages(string $name, callable $view, int $size): Generator
    {
        $seen = null;
        while (true) {
            $page = self::next($name, $view, $size, $seen);
            if ($page === []) {
                return;
            }

            yield $page;
            $seen = $page[count($page) - 1];
        }
    }

    /**
     * The next $size rows, or the first $size when $seen is the walk's own beginning.
     *
     * @param  callable(): Builder  $view
     * @return list<PortalRow>
     */
    private static function next(string $name, callable $view, int $size, ?PortalRow $seen): array
    {
        $query = PortalKeyset::orderable($view(), $name);
        if ($seen !== null) {
            PortalKeyset::after($query, $seen);
        }

        $rows = [];
        foreach ($query->limit($size)->get() as $attributes) {
            $rows[] = PortalRow::from($name, (array) $attributes);
        }

        return $rows;
    }
}
