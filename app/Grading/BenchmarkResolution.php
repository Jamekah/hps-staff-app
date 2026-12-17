<?php

namespace App\Grading;

use App\Models\BenchmarkSet;

/**
 * The outcome of BenchmarkResolver: the active benchmark set to grade with (or none), whether
 * the athlete's own cohort had to fall back to Open, and what the caller must record.
 *
 * A graded result (E7) stamps stamp() — the exact set row, so test + cohort + version — and
 * keeps flag() so officers can see a fallback or an ungraded result.
 */
final class BenchmarkResolution
{
    /** Graded against the gender's Open benchmark because the athlete's age group has none. */
    public const FLAG_COHORT_FALLBACK = 'cohort_fallback';

    /** No benchmark for the athlete's gender: recorded ungraded, never guessed. */
    public const FLAG_NO_BENCHMARK = 'no_benchmark';

    public function __construct(
        public readonly ?BenchmarkSet $set,
        public readonly bool $usedFallback,
        public readonly string $gender,
        public readonly string $ageGroup,
    ) {}

    public function isGraded(): bool
    {
        return $this->set !== null;
    }

    public function flag(): ?string
    {
        return match (true) {
            $this->set === null => self::FLAG_NO_BENCHMARK,
            $this->usedFallback => self::FLAG_COHORT_FALLBACK,
            default => null,
        };
    }

    /**
     * What a graded result stamps so it can always be re-graded against the same thresholds.
     *
     * @return array{benchmark_set_id: int, test_id: int, cohort_id: int, version: int}|null
     */
    public function stamp(): ?array
    {
        if ($this->set === null) {
            return null;
        }

        return [
            'benchmark_set_id' => $this->set->id,
            'test_id' => $this->set->test_id,
            'cohort_id' => $this->set->cohort_id,
            'version' => $this->set->version,
        ];
    }

    /**
     * What the caller records when there is no benchmark: no grade, no points, flagged.
     *
     * @return array{grade: null, score: int, flag: string}
     */
    public function ungradedOutcome(): array
    {
        return ['grade' => null, 'score' => 0, 'flag' => self::FLAG_NO_BENCHMARK];
    }
}
