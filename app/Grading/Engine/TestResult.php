<?php

namespace App\Grading\Engine;

/**
 * One test's outcome for an athlete in a session (schema §5.3 / §7.1).
 *
 * A test is PERFORMED when at least one side earned a graded score; only performed tests count
 * in the session totals. Its contribution is the score (a normal test) or the average of the
 * graded sides (a bilateral test), held exactly in half-points. UNSET and ungraded tests keep
 * their raw result and flag for display, but neither earn nor penalise.
 */
final readonly class TestResult
{
    /**
     * @param  list<SideResult>  $sides  one ("N"), or "L" then "R" for a bilateral test
     */
    public function __construct(
        public int $testId,
        public string $testKey,
        public bool $bilateral,
        public array $sides,
        public int $scoreMax,
        public int $contributionHalves,
        public bool $performed,
    ) {}

    /**
     * The contribution in points (5, 5.5).
     */
    public function contribution(): int|float
    {
        return Points::fromHalves($this->contributionHalves);
    }

    /**
     * The test-level flag: the first side's flag when the test was not performed (ungraded),
     * else null.
     */
    public function flag(): ?string
    {
        if ($this->performed) {
            return null;
        }

        foreach ($this->sides as $side) {
            if ($side->flag !== null) {
                return $side->flag;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $single = $this->bilateral ? null : $this->sides[0];

        return [
            'test_id' => $this->testId,
            'test_key' => $this->testKey,
            'bilateral' => $this->bilateral,
            'sides' => array_map(fn (SideResult $side) => $side->toArray(), $this->sides),
            // For a bilateral test the result, grade and score live on each side.
            'result' => $single?->resultString(),
            'grade' => $single?->grade,
            'score' => $single?->score,
            'contribution' => $this->contribution(),
            'score_max' => $this->scoreMax,
            'performed' => $this->performed,
            'flag' => $this->flag(),
        ];
    }
}
