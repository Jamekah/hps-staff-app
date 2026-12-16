<?php

namespace App\Grading\Engine;

use App\Enums\Gender;
use App\Grading\BenchmarkResolution;
use App\Grading\BenchmarkSetValidator;
use App\Grading\ResolvesBenchmarks;
use App\Models\BenchmarkBand;
use App\Models\BenchmarkSet;
use App\Models\TestDefinition;
use InvalidArgumentException;
use LogicException;

/**
 * The grading engine (Phase 2, E5; schema §5–6): raw trials + the global configuration (tests,
 * scales, benchmark sets) → per-side grades and scores → per-test contributions → the session's
 * acquired / maximum / Total % / overall grade.
 *
 * Deterministic and side-effect free: it never writes, keeps no state between calls and needs
 * no request, user or clock. Benchmarks come through ResolvesBenchmarks (the database-backed
 * resolver by default, or sets held in memory). Persisting what it returns is E7's job.
 */
final class GradingEngine
{
    public function __construct(
        private ResolvesBenchmarks $benchmarks,
        private ResultCalculator $calculator,
    ) {}

    /**
     * Step 1: the test's result from its trials — a decimal string, or null (UNSET).
     *
     * @param  array<array-key, mixed>  $trials
     */
    public function computeResult(TestDefinition $test, array $trials): ?string
    {
        return $this->calculator->computeResult($test, $trials);
    }

    /**
     * Step 2: grade one result (thousandths; null = UNSET) for the athlete's cohort.
     *
     *  - UNSET → no grade, score 0 (no flag: there is simply no result).
     *  - No active benchmark for the cohort (exact → same-gender Open) → score 0, "no_benchmark".
     *  - The band where lo ≤ result < hi → its label and score.
     *  - No band (cannot happen for a validated set) → score 0, "out_of_range".
     */
    public function grade(TestDefinition $test, Gender|string $gender, string $ageGroup, ?int $result, string $side = 'N', ?BenchmarkResolution $resolution = null): SideResult
    {
        if ($result === null) {
            return new SideResult($side, null, null, 0);
        }

        $resolution ??= $this->benchmarks->resolveBenchmarkSet($test, $gender, $ageGroup);

        if ($resolution->set === null) {
            return new SideResult($side, $result, null, 0, SideResult::FLAG_NO_BENCHMARK);
        }

        $band = $this->bandFor($resolution->set, $result);

        if ($band === null) {
            return new SideResult($side, $result, null, 0, SideResult::FLAG_OUT_OF_RANGE, $resolution->stamp(), $resolution->usedFallback);
        }

        return new SideResult($side, $result, $band->label, $band->score, null, $resolution->stamp(), $resolution->usedFallback);
    }

    /**
     * Steps 1–3 for one test. A normal test takes its trials; a bilateral test takes
     * ['left' => trials, 'right' => trials] (or 'L' / 'R') and grades each side independently.
     *
     * @param  array<array-key, mixed>  $input
     */
    public function gradeTest(TestDefinition $test, Gender|string $gender, string $ageGroup, array $input): TestResult
    {
        $scoreMax = $test->gradingScale->score_max
            ?? throw new LogicException("The test {$test->key} is graded by a scale that awards no points.");

        $trialsBySide = $test->bilateral ? $this->bilateralTrials($test, $input) : ['N' => $input];
        $resolution = null;
        $sides = [];

        foreach ($trialsBySide as $side => $trials) {
            $result = $this->calculator->compute($test, $trials);

            // Resolve once per test, and only when there is something to grade.
            if ($result !== null) {
                $resolution ??= $this->benchmarks->resolveBenchmarkSet($test, $gender, $ageGroup);
            }

            $sides[] = $this->grade($test, $gender, $ageGroup, $result, (string) $side, $resolution);
        }

        // Contribution: the score, or the average over the sides actually graded (in halves).
        $graded = array_values(array_filter($sides, fn (SideResult $side) => $side->isGraded()));
        $scores = array_sum(array_map(fn (SideResult $side) => $side->score, $graded));
        $halves = match (count($graded)) {
            0 => 0,
            1 => 2 * $scores,
            default => $scores, // two sides: (L + R) / 2 points = L + R halves
        };

        return new TestResult($test->id, $test->key, $test->bilateral, $sides, $scoreMax, $halves, $graded !== []);
    }

    /**
     * Step 4: grade a whole session for one athlete. Only PERFORMED tests (a graded score) count
     * in acquired and maximum; UNSET and ungraded tests are kept for display only.
     *
     * @param  iterable<array{test: TestDefinition, trials: array<array-key, mixed>}>  $tests
     */
    public function gradeSession(Gender|string $gender, string $ageGroup, iterable $tests): SessionResult
    {
        $gender = $gender instanceof Gender ? $gender->value : $gender;
        $results = [];
        $acquiredHalves = 0;
        $maximum = 0;

        foreach ($tests as $entry) {
            $result = $this->gradeTest($entry['test'], $gender, $ageGroup, $entry['trials']);
            $results[] = $result;

            if ($result->performed) {
                $acquiredHalves += $result->contributionHalves;
                $maximum += $result->scoreMax;
            }
        }

        return new SessionResult($gender, $ageGroup, $results, $acquiredHalves, $maximum);
    }

    /**
     * The band holding the result under lo ≤ x < hi (exact comparison in thousandths).
     */
    public function bandFor(BenchmarkSet $set, int $result): ?BenchmarkBand
    {
        foreach ($set->bands as $band) {
            $lo = BenchmarkSetValidator::toThousandths($band->lowerBound());
            $hi = BenchmarkSetValidator::toThousandths($band->upperBound());

            if (($lo === null || $result >= $lo) && ($hi === null || $result < $hi)) {
                return $band;
            }
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array{L: array<array-key, mixed>, R: array<array-key, mixed>}
     */
    private function bilateralTrials(TestDefinition $test, array $input): array
    {
        $unknown = array_diff(array_keys($input), ['left', 'right', 'L', 'R']);

        if ($unknown !== []) {
            throw new InvalidArgumentException("The bilateral test {$test->key} takes trials per side: ['left' => […], 'right' => […]].");
        }

        $left = $input['left'] ?? $input['L'] ?? [];
        $right = $input['right'] ?? $input['R'] ?? [];

        return ['L' => is_array($left) ? $left : [$left], 'R' => is_array($right) ? $right : [$right]];
    }
}
