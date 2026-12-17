<?php

namespace App\Actions\Results;

use App\Enums\SessionStatus;
use App\Grading\BenchmarkSetValidator;
use App\Grading\CampaignPinResolver;
use App\Grading\Engine\GradingEngine;
use App\Grading\Engine\ResultCalculator;
use App\Grading\Engine\SideResult;
use App\Grading\TrialLayout;
use App\Models\AthleteSessionResult;
use App\Models\Cohort;
use App\Models\SessionParticipant;
use App\Models\TestingSession;
use App\Models\TestResult;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Grades one participant's raw trials with the E5 engine against the CAMPAIGN'S PINNED
 * benchmarks, and persists the snapshot (Phase 2, E7): their AthleteSessionResult plus one
 * TestResult per battery test they have any data for, each stamped with the pinned
 * benchmark_set_id that graded it.
 *
 * Cohort = the athlete's gender (mapped to the benchmark cohort's spelling) + the
 * participant's age group. A participant with no data at all is not stored (never scored 0%).
 * Only while the session is open — callers hold the session row lock.
 */
class GradeParticipant
{
    /**
     * @param  array<int, array<string, array<int|string, string|null>>>  $rawByTest  test id → side → field → value
     */
    public function handle(SessionParticipant $participant, array $rawByTest, ?int $gradedBy = null): ?AthleteSessionResult
    {
        $session = TestingSession::query()->with('campaign.tests.gradingScale')->findOrFail($participant->testing_session_id);

        if ($session->status === SessionStatus::Finalised) {
            throw new LogicException('Results of a finalised session are read-only.');
        }

        return DB::transaction(function () use ($participant, $session, $rawByTest, $gradedBy): ?AthleteSessionResult {
            $existing = AthleteSessionResult::query()->where('session_participant_id', $participant->id)->first();
            $entries = [];
            $layouts = [];

            foreach ($session->campaign->tests as $test) {
                $layout = TrialLayout::for($test);
                $raw = $rawByTest[$test->id] ?? [];

                if ($layout->hasData($raw)) {
                    $layouts[$test->id] = [$layout, $raw];
                    $entries[] = ['test' => $test, 'trials' => $layout->engineInput($raw)];
                }
            }

            if ($existing !== null) {
                TestResult::query()->where('athlete_session_result_id', $existing->id)->delete();
            }

            // No data at all: not part of the session's results (flagged on screen, not 0%).
            if ($entries === []) {
                $existing?->delete();

                return null;
            }

            $athlete = $participant->athlete;
            $rawGender = (string) $athlete->getRawOriginal('gender');
            $gender = Cohort::genderFor($rawGender) ?? ucfirst($rawGender);
            $ageGroup = $participant->age_group->value;

            $engine = new GradingEngine(new CampaignPinResolver($session->campaign), new ResultCalculator);
            $graded = $engine->gradeSession($gender, $ageGroup, $entries);
            $nothingGraded = $graded->maximum === 0;

            $result = $existing ?? new AthleteSessionResult;
            $result->forceFill([
                'testing_session_id' => $session->id,
                'session_participant_id' => $participant->id,
                'athlete_id' => $participant->athlete_id,
                'gender' => $gender,
                'age_group' => $participant->age_group,
                'acquired' => number_format($graded->acquiredHalves / 2, 1, '.', ''),
                'maximum' => $graded->maximum,
                'total_percent' => $nothingGraded ? null : number_format(round($graded->totalPercent(), 3), 3, '.', ''),
                'overall_grade' => $nothingGraded ? null : $graded->overallGrade(),
                'flag' => $nothingGraded ? AthleteSessionResult::FLAG_NOTHING_GRADED : null,
                'graded_by' => $gradedBy,
            ])->save();

            foreach ($graded->tests as $testResult) {
                [, $raw] = $layouts[$testResult->testId];
                $stamp = collect($testResult->sides)->first(fn (SideResult $side) => $side->benchmark !== null);

                $row = new TestResult;
                $row->forceFill([
                    'athlete_session_result_id' => $result->id,
                    'test_definition_id' => $testResult->testId,
                    'benchmark_set_id' => $stamp?->benchmark['benchmark_set_id'],
                    'cohort_fallback' => (bool) $stamp?->cohortFallback,
                    'performed' => $testResult->performed,
                    'contribution' => number_format($testResult->contributionHalves / 2, 1, '.', ''),
                    'score_max' => $testResult->scoreMax,
                    'flag' => $testResult->flag(),
                    'sides' => array_map(fn (SideResult $side) => [
                        'side' => $side->side,
                        'trials' => $raw[$side->side] ?? [],
                        'result' => $side->result === null ? null : BenchmarkSetValidator::fromThousandths($side->result),
                        'grade' => $side->grade,
                        'score' => $side->score,
                        'flag' => $side->flag,
                    ], $testResult->sides),
                ])->save();
            }

            return $result->load('testResults');
        });
    }

    /**
     * The participant's stored raw trials: test id → side → field → value.
     *
     * @return array<int, array<string, array<int|string, string|null>>>
     */
    public function storedRaw(SessionParticipant $participant): array
    {
        $result = AthleteSessionResult::query()->where('session_participant_id', $participant->id)->with('testResults')->first();
        $raw = [];

        if ($result === null) {
            return $raw;
        }

        foreach ($result->testResults as $testResult) {
            foreach ($testResult->sides as $side) {
                $raw[$testResult->test_definition_id][$side['side']] = $side['trials'];
            }
        }

        return $raw;
    }
}
