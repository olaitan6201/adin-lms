<?php

namespace App\Services\Assessment;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The arithmetic behind a component's percentage: how much of it each record it covers carries.
 *
 * Shares are exact at eight decimal places, and the rounding remainder goes to the earliest records so
 * the member shares always add back to the component's percentage. That keeps the gradebook's item
 * weights at one hundred percent whatever maxima the lecturer set.
 */
final class WeightShares
{
    public const SCALE = 8;

    /**
     * @param  list<string>  $maxima
     * @return list<string>
     */
    public static function distribute(BigDecimal $weight, array $maxima): array
    {
        if ($maxima === []) {
            return [];
        }

        $units = $weight->toScale(self::SCALE)->getUnscaledValue();
        $ceiling = self::total($maxima);
        $shares = self::truncate($units, $maxima, $ceiling);
        $shares = self::giveRemainder($units, $shares);

        return array_map(
            fn (BigInteger $units): string => self::plain(BigDecimal::ofUnscaledValue($units, self::SCALE)),
            $shares,
        );
    }

    /** The stored decimal without the fractional padding the server database keeps. */
    public static function plain(BigDecimal $value): string
    {
        return (string) $value->toScale(self::SCALE)->strippedOfTrailingZeros();
    }

    /** @param  list<string>  $maxima */
    private static function total(array $maxima): BigDecimal
    {
        $ceiling = BigDecimal::zero();
        foreach ($maxima as $maximum) {
            $ceiling = $ceiling->plus($maximum);
        }

        return $ceiling;
    }

    /**
     * @param  list<string>  $maxima
     * @return list<BigInteger>
     */
    private static function truncate(BigInteger $units, array $maxima, BigDecimal $ceiling): array
    {
        $shares = [];
        foreach ($maxima as $maximum) {
            $shares[] = BigRational::of($units)->multipliedBy($maximum)->dividedBy($ceiling->toBigRational())
                ->toScale(0, RoundingMode::Down)
                ->toBigInteger();
        }

        return $shares;
    }

    /**
     * @param  list<BigInteger>  $shares
     * @return list<BigInteger>
     */
    private static function giveRemainder(BigInteger $units, array $shares): array
    {
        $allocated = BigInteger::zero();
        foreach ($shares as $share) {
            $allocated = $allocated->plus($share);
        }

        $remainder = $units->minus($allocated)->toInt();
        for ($index = 0; $index < $remainder; $index++) {
            $position = $index % count($shares);
            $shares[$position] = $shares[$position]->plus(1);
        }

        return $shares;
    }
}
