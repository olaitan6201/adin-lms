<?php

namespace App\Services\Integrity;

/**
 * The arithmetic behind the bundled engine: normalise, shingle, sign, and read a signature back.
 *
 * Kept apart from the contract adapter so the sampling maths can be read on its own. Everything here is
 * deterministic and self-contained — no network, no package, no state beyond the configured slot count
 * and n-gram length.
 *
 * The permutations are evaluated in the field of Mersenne prime 2^31-1 on purpose. PHP turns an integer
 * overflow into a float, which would quietly corrupt a `(a + s*b) mod p` signature built from 62-bit
 * digests; two 31-bit halves taken from one MD5 keep every product inside int64.
 */
final class ShingleSignature
{
    /** Mersenne prime 2^31-1, the field the slot permutations are evaluated in. */
    private const PRIME = 2147483647;

    /** N-grams past this count are dropped so one very long script cannot pin a worker. */
    private const MAX_SHINGLES = 20000;

    public function __construct(private int $slots, private int $length) {}

    /**
     * Lower-cased letter/number runs. Punctuation and layout carry no authorship, so a submission that
     * reuses another's wording but reformats it still produces overlapping n-grams.
     *
     * @return list<string>
     */
    public function words(string $text): array
    {
        $spaced = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)) ?? '';

        return array_values(array_filter(explode(' ', $spaced), static fn (string $word): bool => $word !== ''));
    }

    /**
     * @param  list<string>  $words
     * @return array{0: list<int>, 1: list<int|null>, 2: bool} slots, the n-gram each slot came from, truncation
     */
    public function signature(array $words): array
    {
        $slots = array_fill(0, $this->slots, self::PRIME);
        $origins = array_fill(0, $this->slots, null);
        $seen = [];
        $truncated = false;

        foreach ($this->shingles($words) as $position => $shingle) {
            if (isset($seen[$shingle])) {
                continue;
            }

            $seen[$shingle] = true;

            if (count($seen) > self::MAX_SHINGLES) {
                $truncated = true;

                break;
            }

            [$shift, $step] = $this->permutation($shingle);

            for ($slot = 0; $slot < $this->slots; $slot++) {
                $value = ($shift + $slot * $step) % self::PRIME;

                if ($value < $slots[$slot]) {
                    $slots[$slot] = $value;
                    $origins[$slot] = $position;
                }
            }
        }

        return [$slots, $origins, $truncated];
    }

    /** Two multipliers taken from one digest give each slot its own ordering of the same n-gram. */
    private function permutation(string $shingle): array
    {
        $halves = unpack('Na/Nb', substr(hash('md5', $shingle, true), 0, 8));

        return [
            ((int) ($halves['a'] ?? 0)) % self::PRIME,
            max(1, ((int) ($halves['b'] ?? 0)) % self::PRIME),
        ];
    }

    /** @param list<string> $words @return array<int, string> start position => n-gram */
    private function shingles(array $words): array
    {
        $count = count($words);

        if ($count === 0) {
            return [];
        }

        if ($count < $this->length) {
            return [0 => implode(' ', $words)];
        }

        $shingles = [];

        for ($start = 0; $start + $this->length <= $count; $start++) {
            $shingles[$start] = implode(' ', array_slice($words, $start, $this->length));
        }

        return $shingles;
    }

    /**
     * The slots on which both signatures put the same n-gram first.
     *
     * @param  list<int>  $mine
     * @param  list<int>  $theirs
     * @return list<int>
     */
    public function agreement(array $mine, array $theirs): array
    {
        $agreed = [];

        foreach ($mine as $slot => $value) {
            if ($value !== self::PRIME && ($theirs[$slot] ?? null) === $value) {
                $agreed[] = $slot;
            }
        }

        return $agreed;
    }

    /**
     * Consecutive n-gram positions are one longer phrase, so a marker reads wording rather than a number.
     * Only the subject's own words are cut from: the other script is represented by its signature alone.
     *
     * @param  array<int, int|null>  $origins
     * @param  list<string>  $words
     * @return array{0: list<string>, 1: int}
     */
    public function phrases(array $slots, array $origins, array $words, int $limit): array
    {
        $runs = $this->runs($this->positions($slots, $origins));
        $shared = 0;

        foreach ($runs as $run) {
            $shared += $run[1] - $run[0] + $this->length;
        }

        $cut = array_slice($runs, 0, $limit);
        $phrases = array_map(
            fn (array $run): string => implode(' ', array_slice($words, $run[0], $run[1] - $run[0] + $this->length)),
            $cut,
        );

        return [array_values($phrases), $shared];
    }

    /**
     * @param  list<int>  $slots
     * @param  array<int, int|null>  $origins
     * @return list<int>
     */
    private function positions(array $slots, array $origins): array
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
    private function runs(array $positions): array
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
