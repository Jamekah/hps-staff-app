<?php

namespace App\Reports;

use App\Models\BenchmarkSet;
use App\Models\TestDefinition;
use App\Models\TestResult;
use App\Testing\Progression;

/**
 * Text formatting shared by the Testing reports and pages (ported from the Hub), so they say
 * the same thing the same way.
 */
final class ReportFormat
{
    /**
     * "78.6%" from "78.571"; null → null.
     */
    public static function percent(mixed $percent): ?string
    {
        return $percent === null ? null : number_format((float) $percent, 1, '.', '').'%';
    }

    /**
     * "5" from "5.0"; "5.5" stays.
     */
    public static function points(mixed $points): string
    {
        return rtrim(rtrim(number_format((float) $points, 1, '.', ''), '0'), '.');
    }

    /**
     * Raw trials as entered: "33, 35" (blanks skipped); composite: "reach 240, jump 295".
     *
     * @param  array<array-key, string|null>  $trials
     */
    public static function trials(array $trials): string
    {
        $parts = [];

        foreach ($trials as $key => $value) {
            if ($value !== null && $value !== '') {
                $parts[] = is_string($key) ? $key.' '.$value : (string) $value;
            }
        }

        return implode(', ', $parts);
    }

    /**
     * The benchmark a result was graded under: "Male, v2" (+ " (fallback cohort)"). HPS cohorts
     * label as the gender only — the hidden adult age group is never printed.
     */
    public static function benchmark(?BenchmarkSet $set, bool $fallback = false): ?string
    {
        if ($set === null) {
            return null;
        }

        return $set->cohort->label().', v'.$set->version.($fallback ? ' (fallback cohort)' : '');
    }

    /**
     * Readable flag for a test result.
     */
    public static function testFlag(TestResult $result): ?string
    {
        return match ($result->flag) {
            null => null,
            'no_benchmark' => 'ungraded — no benchmark',
            'out_of_range' => 'out of benchmark range',
            default => str_replace('_', ' ', (string) $result->flag),
        };
    }

    /**
     * A raw change, signed and labelled by the test's direction: "-0.25 s, improved".
     */
    public static function rawChange(TestDefinition $test, ?string $change, ?string $indicator): ?string
    {
        if ($change === null || $indicator === null) {
            return null;
        }

        $signed = ((float) $change > 0 ? '+' : '').$change.' '.$test->unit;

        return $signed.', '.match ($indicator) {
            Progression::IMPROVED => 'improved',
            Progression::DECLINED => 'declined',
            default => 'same',
        };
    }

    /**
     * Overall change: "+14.3%, progression", "Baseline", "not available".
     */
    public static function overallChange(?string $delta, string $status, bool $baseline): string
    {
        if ($baseline) {
            return 'Baseline';
        }

        if ($delta === null) {
            return 'not available';
        }

        return ((float) $delta > 0 ? '+' : '').number_format((float) $delta, 1, '.', '').'%, '.$status;
    }

    /**
     * Points change for a test: "+1 pts, progression", "Baseline".
     */
    public static function scoreChange(?string $delta, string $status): string
    {
        if ($delta === null) {
            return $status === Progression::NOT_AVAILABLE ? 'Baseline' : $status;
        }

        return ((float) $delta > 0 ? '+' : '').self::points($delta).' pts, '.$status;
    }
}
