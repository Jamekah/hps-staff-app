<?php

namespace App\Testing;

use App\Enums\SessionStatus;
use App\Enums\TestDirection;
use App\Grading\BenchmarkSetValidator;
use App\Grading\Engine\OverallGrade;
use App\Models\AthleteSessionResult;
use App\Models\Campaign;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\TestResult;
use Illuminate\Support\Collection;

/**
 * Session-over-session progression (ported from the Hub; schema §7.3), derived on read from the
 * frozen results of ONE campaign — its battery and benchmark pins are constant, so comparisons are
 * valid. Never compares across campaigns. Only FINALISED sessions are compared (their results
 * are the immutable record); identical stored results always give identical output.
 *
 *  - Overall: each session-with-a-result compares to the athlete's most recent PRIOR session
 *    with a (graded) result in the campaign — so missed sessions and returns are handled. No
 *    prior → the BASELINE (not_available). overall_delta = total% (N) − total% (prior):
 *    > 0 progression, < 0 regression, 0 unchanged.
 *  - Per test, independently: compare to the most recent prior session where THAT test was
 *    graded for the athlete. score_delta = contribution (N) − contribution (prior) — scores
 *    already encode direction, so > 0 is always an improvement. The raw change is shown signed
 *    and DIRECTION-NORMALISED: for a lower-is-better test a smaller value (a faster sprint) is
 *    "improved".
 *  - Ideal athlete (derived, optional — schema §7.4): every performed test scored at least
 *    "Good" (5 of 7; on other scales the same share of the maximum, e.g. Pass on sprint_3), the
 *    overall grade is Good–Excellent, and the overall status is progression (or the baseline).
 *
 * All arithmetic is exact (thousandths and half-points), as in the grading engine.
 *
 * @phpstan-type SideChange array{side: string, result: string|null, grade: string|null, score: int, prior_result: string|null, change: string|null, indicator: string|null}
 * @phpstan-type TestEntry array{test: TestDefinition, performed: bool, contribution: string, score_max: int, flag: string|null, prior_session_id: int|null, score_delta: string|null, status: string, sides: list<SideChange>}
 * @phpstan-type TimelineEntry array{session_id: int, session: TestingSession, result: AthleteSessionResult, percent: string|null, overall_grade: string|null, baseline: bool, prior_session_id: int|null, overall_delta: string|null, status: string, tests: array<int, TestEntry>, ideal: bool}
 */
class Progression
{
    public const PROGRESSION = 'progression';

    public const REGRESSION = 'regression';

    public const UNCHANGED = 'unchanged';

    public const NOT_AVAILABLE = 'not_available';

    public const IMPROVED = 'improved';

    public const DECLINED = 'declined';

    public const SAME = 'same';

    /** Overall grades counted as Good or better for the ideal-athlete flag. */
    private const GOOD_OR_BETTER = [OverallGrade::GOOD, OverallGrade::VERY_GOOD, OverallGrade::EXCELLENT];

    /**
     * Every athlete with a result in the campaign's finalised sessions: athlete id → their
     * sessions in order, each compared as described above.
     *
     * @return array<int, list<TimelineEntry>>
     */
    public function forCampaign(Campaign $campaign): array
    {
        $sessions = $this->finalisedSessions($campaign);
        $tests = $campaign->tests()->get()->keyBy('id');

        return AthleteSessionResult::query()
            ->whereIn('testing_session_id', $sessions->keys())
            ->with('testResults')
            ->get()
            ->groupBy('athlete_id')
            ->map(fn (Collection $results) => $this->timeline($results, $sessions, $tests))
            ->all();
    }

    /**
     * One athlete's sessions in the campaign, compared (empty when they have no result).
     *
     * @return list<TimelineEntry>
     */
    public function forAthlete(Campaign $campaign, int $athleteId): array
    {
        $sessions = $this->finalisedSessions($campaign);

        $results = AthleteSessionResult::query()
            ->whereIn('testing_session_id', $sessions->keys())
            ->where('athlete_id', $athleteId)
            ->with('testResults')
            ->get();

        return $results->isEmpty() ? [] : $this->timeline($results, $sessions, $campaign->tests()->get()->keyBy('id'));
    }

    /**
     * The campaign's finalised sessions in session order, keyed by id.
     *
     * @return Collection<int, TestingSession>
     */
    public function finalisedSessions(Campaign $campaign): Collection
    {
        return $campaign->sessions()->ordered()->where('status', SessionStatus::Finalised)->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, AthleteSessionResult>  $results  one athlete's
     * @param  Collection<int, TestingSession>  $sessions  in order, keyed by id
     * @param  Collection<int, TestDefinition>  $tests  the battery, in order, keyed by id
     * @return list<TimelineEntry>
     */
    private function timeline(Collection $results, Collection $sessions, Collection $tests): array
    {
        $order = $sessions->keys()->flip();
        $results = $results->sortBy(fn (AthleteSessionResult $result) => $order[$result->testing_session_id])->values();

        $priorOverall = null; // the last entry with a graded total
        $priorByTest = [];    // test id → [session id, TestResult] of its last graded result
        $timeline = [];

        foreach ($results as $result) {
            $session = $sessions[$result->testing_session_id];
            $percent = BenchmarkSetValidator::toThousandths($result->total_percent);

            // Overall.
            if ($percent === null) {
                [$status, $delta, $priorSessionId, $baseline] = [self::NOT_AVAILABLE, null, null, false];
            } elseif ($priorOverall === null) {
                [$status, $delta, $priorSessionId, $baseline] = [self::NOT_AVAILABLE, null, null, true];
            } else {
                $deltaThousandths = $percent - $priorOverall['percent'];
                [$status, $delta, $priorSessionId, $baseline] = [self::statusFor($deltaThousandths), BenchmarkSetValidator::fromThousandths($deltaThousandths), $priorOverall['session_id'], false];
            }

            // Per test, in battery order.
            $byTest = $result->testResults->keyBy('test_definition_id');
            $testEntries = [];

            foreach ($tests as $testId => $test) {
                $current = $byTest->get($testId);

                if ($current === null) {
                    continue;
                }

                $prior = $current->performed ? ($priorByTest[$testId] ?? null) : null;
                $testEntries[$testId] = $this->compareTest($test, $current, $prior);
            }

            $entry = [
                'session_id' => $session->id,
                'session' => $session,
                'result' => $result,
                'percent' => $percent === null ? null : BenchmarkSetValidator::fromThousandths($percent),
                'overall_grade' => $result->overall_grade,
                'baseline' => $baseline,
                'prior_session_id' => $priorSessionId,
                'overall_delta' => $delta,
                'status' => $status,
                'tests' => $testEntries,
            ];
            $entry['ideal'] = $this->isIdeal($entry, $result);
            $timeline[] = $entry;

            if ($percent !== null) {
                $priorOverall = ['percent' => $percent, 'session_id' => $session->id];
            }

            foreach ($result->testResults as $testResult) {
                if ($testResult->performed) {
                    $priorByTest[$testResult->test_definition_id] = [$session->id, $testResult];
                }
            }
        }

        return $timeline;
    }

    /**
     * @param  array{0: int, 1: TestResult}|null  $prior
     * @return TestEntry
     */
    private function compareTest(TestDefinition $test, TestResult $current, ?array $prior): array
    {
        $entry = [
            'test' => $test,
            'performed' => $current->performed,
            'contribution' => $current->contribution,
            'score_max' => $current->score_max,
            'flag' => $current->flag,
            'prior_session_id' => null,
            'score_delta' => null,
            'status' => self::NOT_AVAILABLE,
            'sides' => [],
        ];

        $priorSides = [];

        if ($prior !== null) {
            [$priorSessionId, $priorResult] = $prior;
            $halves = self::halves($current->contribution) - self::halves($priorResult->contribution);

            $entry['prior_session_id'] = $priorSessionId;
            $entry['score_delta'] = self::formatHalves($halves);
            $entry['status'] = self::statusFor($halves);
            $priorSides = collect($priorResult->sides)->keyBy('side');
        }

        foreach ($current->sides as $side) {
            $now = BenchmarkSetValidator::toThousandths($side['result']);
            $before = BenchmarkSetValidator::toThousandths($priorSides[$side['side']]['result'] ?? null);
            $change = $now !== null && $before !== null ? $now - $before : null;

            $entry['sides'][] = [
                'side' => $side['side'],
                'result' => $side['result'],
                'grade' => $side['grade'],
                'score' => $side['score'],
                'prior_result' => $before === null ? null : BenchmarkSetValidator::fromThousandths($before),
                'change' => $change === null ? null : BenchmarkSetValidator::fromThousandths($change),
                'indicator' => $change === null ? null : self::indicatorFor($test->direction, $change),
            ];
        }

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function isIdeal(array $entry, AthleteSessionResult $result): bool
    {
        if (! in_array($result->overall_grade, self::GOOD_OR_BETTER, true)
            || ! ($entry['status'] === self::PROGRESSION || $entry['baseline'] === true)) {
            return false;
        }

        $performed = $result->testResults->filter(fn (TestResult $testResult) => $testResult->performed);

        // At least "Good" on every performed test: contribution ≥ 5/7 of its maximum (exact).
        return $performed->isNotEmpty() && $performed->every(
            fn (TestResult $testResult) => self::halves($testResult->contribution) * 7 >= $testResult->score_max * 5 * 2,
        );
    }

    private static function statusFor(int $delta): string
    {
        return match (true) {
            $delta > 0 => self::PROGRESSION,
            $delta < 0 => self::REGRESSION,
            default => self::UNCHANGED,
        };
    }

    /**
     * Improved / declined / same for a raw change, by the test's direction.
     */
    public static function indicatorFor(TestDirection $direction, int $change): string
    {
        $better = $direction === TestDirection::LowerIsBetter ? -$change : $change;

        return match (true) {
            $better > 0 => self::IMPROVED,
            $better < 0 => self::DECLINED,
            default => self::SAME,
        };
    }

    private static function halves(mixed $points): int
    {
        return intdiv((int) BenchmarkSetValidator::toThousandths($points), 500);
    }

    private static function formatHalves(int $halves): string
    {
        return BenchmarkSetValidator::fromThousandths($halves * 500);
    }
}
