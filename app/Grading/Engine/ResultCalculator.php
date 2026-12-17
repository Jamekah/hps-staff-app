<?php

namespace App\Grading\Engine;

use App\Enums\ResultRule;
use App\Grading\BenchmarkSetValidator;
use App\Models\TestDefinition;
use InvalidArgumentException;

/**
 * Step 1 of the grading engine (schema §5.1): collapse a test's trials into ONE result.
 *
 *  - Only finite numbers count. Blank, null and non-numeric entries are discarded — never
 *    coerced to 0: a 0 is a real measurement, a blank is absence.
 *  - max → the highest valid trial; min → the lowest; single → the (first) valid trial;
 *    jumpReach → jump − reach, only when BOTH parts are present.
 *  - No valid trial → null (UNSET): the test is skipped entirely in aggregation.
 *
 * Results are exact: whole thousandths (the benchmark columns' precision), never floats. A value
 * with more than 3 decimal places is refused (entry validation in E7 keeps them out).
 */
final class ResultCalculator
{
    /**
     * @param  array<array-key, mixed>  $trials  a list of values; for jumpReach, ['reach' => …, 'jump' => …]
     *                                           (or a two-value list in that order)
     * @return int|null thousandths, or null for UNSET
     */
    public function compute(TestDefinition $test, array $trials): ?int
    {
        if ($test->result_rule === ResultRule::JumpReach) {
            [$reachKey, $jumpKey] = ResultRule::JUMP_REACH_FIELDS;
            $reach = self::parse($trials[$reachKey] ?? (array_is_list($trials) ? ($trials[0] ?? null) : null));
            $jump = self::parse($trials[$jumpKey] ?? (array_is_list($trials) ? ($trials[1] ?? null) : null));

            return $reach === null || $jump === null ? null : $jump - $reach;
        }

        $valid = array_values(array_filter(array_map(self::parse(...), array_values($trials)), fn (?int $value) => $value !== null));

        if ($valid === []) {
            return null;
        }

        return match ($test->result_rule) {
            ResultRule::Max => max($valid),
            ResultRule::Min => min($valid),
            ResultRule::Single => $valid[0],
        };
    }

    /**
     * The result as a canonical decimal string ("55", "1.38"), or null for UNSET.
     *
     * @param  array<array-key, mixed>  $trials
     */
    public function computeResult(TestDefinition $test, array $trials): ?string
    {
        $result = $this->compute($test, $trials);

        return $result === null ? null : BenchmarkSetValidator::fromThousandths($result);
    }

    /**
     * One trial value as thousandths; null when it is absent (blank, null, non-numeric, NaN, ±∞).
     */
    public static function parse(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === null || $value === '' || is_bool($value) || ! is_numeric($value) || (is_float($value) && ! is_finite($value))) {
            return null;
        }

        $text = (string) $value;

        try {
            return BenchmarkSetValidator::toThousandths($text);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException("“{$text}” has more precision than results keep (3 decimal places).");
        }
    }
}
