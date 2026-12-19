<?php

namespace App\Services\Assessment;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * The institutional precision for a percentage: two decimal places, whether the figure was just computed or
 * is a weight a desk reads back. The stored division keeps the eight decimals `WeightShares` needs so a
 * component's members still add to its percentage — rounding happens where a person reads the number, never
 * inside the arithmetic that produced it.
 */
final class PercentPoints
{
    public const SCALE = 2;

    /** The stored form of a computed percentage, rounded under the policy's own rule. */
    public static function of(BigRational $value, RoundingMode $mode = RoundingMode::HalfUp): string
    {
        return (string) $value->toScale(self::SCALE, $mode);
    }

    /** A percentage as a person reads it: two decimal places, without the padding the database keeps. */
    public static function shown(BigRational|BigDecimal|string|null $value, RoundingMode $mode = RoundingMode::HalfUp): string
    {
        if ($value === null) {
            return '0';
        }

        $percentage = is_string($value) ? BigDecimal::of($value) : $value;

        return DeskPoints::show((string) $percentage->toScale(self::SCALE, $mode));
    }
}
