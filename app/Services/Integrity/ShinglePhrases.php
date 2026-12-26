<?php

namespace App\Services\Integrity;

/**
 * The wording two scripts share, cut out of the subject's own text.
 *
 * A signature says how much of a script agrees; this says which words. Consecutive n-gram positions are one
 * longer phrase, so a marker reads wording rather than a number. Only the subject's own words are cut from: the
 * other script is represented by its signature alone.
 */
final class ShinglePhrases
{
    /**
     * @param  array<int, int|null>  $origins
     * @param  list<string>  $words
     * @return array{0: list<string>, 1: int} the longest phrases first, and how many words they cover
     */
    public static function cut(array $slots, array $origins, array $words, int $limit, int $length): array
    {
        $runs = self::runs(self::positions($slots, $origins));
        $shared = 0;

        foreach ($runs as $run) {
            $shared += $run[1] - $run[0] + $length;
        }

        $cut = array_slice($runs, 0, $limit);
        $phrases = array_map(
            fn (array $run): string => implode(' ', array_slice($words, $run[0], $run[1] - $run[0] + $length)),
            $cut,
        );

        return [array_values($phrases), $shared];
    }

    /**
     * @param  list<int>  $slots
     * @param  array<int, int|null>  $origins
     * @return list<int>
     */
    private static function positions(array $slots, array $origins): array
    {
        $positions = [];

        foreach ($slots as $slot) {
            if (isset($origins[$slot])) {
                $positions[] = (int) $origins[$slot];
            }
        }

        return $positions;
    }

    /**
     * @param  list<int>  $positions
     * @return list<array{0: int, 1: int}> longest run first
     */
    private static function runs(array $positions): array
    {
        $unique = array_values(array_unique($positions));
        sort($unique);
        $runs = [];

        foreach ($unique as $position) {
            $last = array_key_last($runs);

            if ($last !== null && $position === $runs[$last][1] + 1) {
                $runs[$last][1] = $position;

                continue;
            }

            $runs[] = [$position, $position];
        }

        usort($runs, fn (array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));

        return $runs;
    }
}
