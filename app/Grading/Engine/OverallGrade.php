<?php

namespace App\Grading\Engine;

use App\Grading\BenchmarkSetValidator;

/**
 * The overall grade (overall_6) for a session's Total % (schema §6.2) — applied to the
 * percentage, never through a benchmark set:
 *
 *   Excellent      > 90            (strictly: exactly 90 is Very Good)
 *   Very Good      74 ≤ % ≤ 90     (upper-INCLUSIVE)
 *   Good           58 ≤ % < 74
 *   Average        42 ≤ % < 58
 *   Below Average  26 ≤ % < 42
 *   Poor           < 26
 *
 * Compared exactly — from the acquired / maximum fraction, or a percentage given to at most 3
 * decimal places — so 63 / 70 is exactly 90 (Very Good), never 90.00000000000001.
 */
final class OverallGrade
{
    public const EXCELLENT = 'Excellent';

    public const VERY_GOOD = 'Very Good';

    public const GOOD = 'Good';

    public const AVERAGE = 'Average';

    public const BELOW_AVERAGE = 'Below Average';

    public const POOR = 'Poor';

    /** The labels, worst first (the overall_6 scale's bands). */
    public const LABELS = [self::POOR, self::BELOW_AVERAGE, self::AVERAGE, self::GOOD, self::VERY_GOOD, self::EXCELLENT];

    /**
     * The grade for acquired / maximum (any positive denominator; maximum 0 → 0% → Poor).
     */
    public static function forFraction(int $numerator, int $denominator): string
    {
        if ($denominator <= 0) {
            return self::POOR;
        }

        // percent ⋚ t  ⇔  numerator × 100 ⋚ t × denominator (exact integers)
        $scaled = $numerator * 100;

        return match (true) {
            $scaled > 90 * $denominator => self::EXCELLENT,
            $scaled >= 74 * $denominator => self::VERY_GOOD,
            $scaled >= 58 * $denominator => self::GOOD,
            $scaled >= 42 * $denominator => self::AVERAGE,
            $scaled >= 26 * $denominator => self::BELOW_AVERAGE,
            default => self::POOR,
        };
    }

    /**
     * The grade for a percentage given as a number (at most 3 decimal places), e.g. 90.01.
     */
    public static function forPercent(int|float|string $percent): string
    {
        return self::forFraction((int) BenchmarkSetValidator::toThousandths($percent), 100_000);
    }
}
