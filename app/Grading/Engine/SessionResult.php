<?php

namespace App\Grading\Engine;

/**
 * An athlete's graded session (schema §6 / §7.1): every test's outcome plus the totals over the
 * PERFORMED tests only — the shape E7 persists (adding the stamps and cohort it records).
 *
 *   acquired     = Σ contribution            (performed tests)
 *   maximum      = Σ scale score_max          (performed tests: sprints 3, others 7)
 *   totalPercent = acquired / maximum × 100   (0 when nothing was performed)
 *   overallGrade = overall_6 on that exact fraction
 */
final readonly class SessionResult
{
    /**
     * @param  list<TestResult>  $tests
     */
    public function __construct(
        public string $gender,
        public string $ageGroup,
        public array $tests,
        public int $acquiredHalves,
        public int $maximum,
    ) {}

    public function acquired(): int|float
    {
        return Points::fromHalves($this->acquiredHalves);
    }

    /**
     * Total % (full precision; round only for display).
     */
    public function totalPercent(): float
    {
        return $this->maximum > 0 ? $this->acquiredHalves / 2 / $this->maximum * 100 : 0.0;
    }

    public function overallGrade(): string
    {
        return OverallGrade::forFraction($this->acquiredHalves, 2 * $this->maximum);
    }

    public function performedCount(): int
    {
        return count(array_filter($this->tests, fn (TestResult $test) => $test->performed));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'cohort' => ['gender' => $this->gender, 'age_group' => $this->ageGroup],
            'tests' => array_map(fn (TestResult $test) => $test->toArray(), $this->tests),
            'acquired' => $this->acquired(),
            'maximum' => $this->maximum,
            'total_percent' => $this->totalPercent(),
            'overall_grade' => $this->overallGrade(),
        ];
    }
}
