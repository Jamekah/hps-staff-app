<?php

namespace App\Grading\Engine;

use App\Grading\BenchmarkSetValidator;

/**
 * One graded side of a test (schema §5.2): "N" for a normal test, "L" / "R" for a bilateral one.
 *
 * $result is exact thousandths (null = UNSET). $benchmark is the stamp of the set that graded it
 * (set id, test, cohort, version) — what E7 persists so the grade stays reproducible.
 */
final readonly class SideResult
{
    public const FLAG_NO_BENCHMARK = 'no_benchmark';

    public const FLAG_OUT_OF_RANGE = 'out_of_range';

    /**
     * @param  array{benchmark_set_id: int, test_id: int, cohort_id: int, version: int}|null  $benchmark
     */
    public function __construct(
        public string $side,
        public ?int $result,
        public ?string $grade,
        public int $score,
        public ?string $flag = null,
        public ?array $benchmark = null,
        public bool $cohortFallback = false,
    ) {}

    /**
     * Earned a graded score (a band matched).
     */
    public function isGraded(): bool
    {
        return $this->grade !== null;
    }

    public function resultString(): ?string
    {
        return $this->result === null ? null : BenchmarkSetValidator::fromThousandths($this->result);
    }

    /**
     * @return array{side: string, result: string|null, grade: string|null, score: int, flag: string|null, benchmark: array{benchmark_set_id: int, test_id: int, cohort_id: int, version: int}|null, cohort_fallback: bool}
     */
    public function toArray(): array
    {
        return [
            'side' => $this->side,
            'result' => $this->resultString(),
            'grade' => $this->grade,
            'score' => $this->score,
            'flag' => $this->flag,
            'benchmark' => $this->benchmark,
            'cohort_fallback' => $this->cohortFallback,
        ];
    }
}
