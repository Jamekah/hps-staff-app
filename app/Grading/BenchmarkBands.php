<?php

namespace App\Grading;

use App\Enums\TestDirection;
use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use InvalidArgumentException;

/**
 * A benchmark set expressed as its SHARED CUT POINTS (Phase 2, E4): the values adjacent bands
 * meet at, ascending the measurement axis. Building bands from cut points makes them contiguous
 * and exhaustive by construction — band 1 is open below, band k is [cut(k-1), cut(k)), the last
 * band is open above — under the canonical lo ≤ x < hi convention.
 *
 * Labels and scores always come from the test's grading scale, laid out by the test's
 * direction: higher-is-better → worst grade at the lowest results; lower-is-better → best grade
 * at the lowest results (the fastest time).
 */
final class BenchmarkBands
{
    /**
     * The scale's bands in measurement order (lowest results first).
     *
     * @return list<array{label: string, score: int}>
     */
    public static function labelsUpTheAxis(GradingScale $scale, TestDirection $direction): array
    {
        $bands = array_values($scale->bands
            ->map(fn (GradingScaleBand $band) => ['label' => $band->label, 'score' => (int) $band->score])
            ->all());

        return $direction === TestDirection::LowerIsBetter ? array_reverse($bands) : $bands;
    }

    /**
     * Contiguous bands from ascending cut points (canonical decimal strings).
     *
     * @param  list<string>  $cuts  one fewer than the scale has bands
     * @return list<array{label: string, score: int, lo: string|null, hi: string|null}>
     */
    public static function fromCuts(GradingScale $scale, TestDirection $direction, array $cuts): array
    {
        $labels = self::labelsUpTheAxis($scale, $direction);
        $last = count($labels) - 1;

        if (count($cuts) !== $last) {
            throw new InvalidArgumentException(sprintf('“%s” has %d bands, so it needs %d cut points; %d given.', $scale->key, count($labels), $last, count($cuts)));
        }

        $bands = [];

        foreach ($labels as $i => $band) {
            $bands[] = [
                'label' => $band['label'],
                'score' => $band['score'],
                'lo' => $i === 0 ? null : BenchmarkSetValidator::canonical($cuts[$i - 1]),
                'hi' => $i === $last ? null : BenchmarkSetValidator::canonical($cuts[$i]),
            ];
        }

        return $bands;
    }

    /**
     * The shared cut points of a contiguous set given lowest values first: every band's upper
     * bound except the last's. Refuses a set whose bands do not meet exactly.
     *
     * @param  list<array{lo: mixed, hi: mixed}>  $bands
     * @return list<string>
     */
    public static function cutsOf(array $bands): array
    {
        $cuts = [];

        for ($i = 0; $i < count($bands) - 1; $i++) {
            $hi = BenchmarkSetValidator::canonical($bands[$i]['hi']);
            $nextLo = BenchmarkSetValidator::canonical($bands[$i + 1]['lo']);

            if ($hi === null || $hi !== $nextLo) {
                throw new InvalidArgumentException(sprintf('Band %d ends at %s but band %d starts at %s: not contiguous.', $i + 1, $hi ?? '+∞', $i + 2, $nextLo ?? '−∞'));
            }

            $cuts[] = $hi;
        }

        return $cuts;
    }
}
