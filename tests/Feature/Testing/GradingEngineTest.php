<?php

namespace Tests\Feature\Testing;

use App\Enums\Gender;
use App\Grading\BenchmarkResolution;
use App\Grading\BenchmarkResolver;
use App\Grading\Engine\GradingEngine;
use App\Grading\Engine\OverallGrade;
use App\Grading\Engine\ResultCalculator;
use App\Grading\Engine\SideResult;
use App\Grading\ResolvesBenchmarks;
use App\Models\BenchmarkBand;
use App\Models\BenchmarkSet;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * The grading engine (ported from the Hub's E5 suite): pure, deterministic logic over the
 * seeded HPS adult battery and, where noted, benchmark sets held in memory.
 */
class GradingEngineTest extends TestCase
{
    use RefreshDatabase;

    private function engine(): GradingEngine
    {
        return app(GradingEngine::class);
    }

    private function test(string $key): TestDefinition
    {
        return TestDefinition::query()->where('key', $key)->with('gradingScale.bands')->firstOrFail();
    }

    /**
     * @param  array<array-key, mixed>  $trials
     * @return array{test: TestDefinition, trials: array<array-key, mixed>}
     */
    private function entry(string $key, array $trials): array
    {
        return ['test' => $this->test($key), 'trials' => $trials];
    }

    private function cohortId(string $gender): int
    {
        return (int) DB::table('cohorts')->where('gender', $gender)->where('age_group', 'Open')->value('id');
    }

    private function grade(TestDefinition $test, string $value, string $gender = 'Male', string $ageGroup = 'Open'): SideResult
    {
        return $this->engine()->grade($test, $gender, $ageGroup, ResultCalculator::parse($value));
    }

    public function test_locked_regression_holly_11_of_14_is_78_6_percent_very_good(): void
    {
        $session = $this->engine()->gradeSession('Male', 'Open', [
            $this->entry('sit_and_reach', [33, 35, '']),                       // max → 35 cm
            $this->entry('vertical_reach_jump', ['reach' => 240, 'jump' => 295]), // 295 − 240 = 55 cm
        ]);

        [$sit, $vrj] = $session->tests;

        $this->assertSame('35', $sit->sides[0]->resultString());
        $this->assertSame('Very Good', $sit->sides[0]->grade);
        $this->assertSame(6, $sit->sides[0]->score);
        $this->assertSame('55', $vrj->sides[0]->resultString());
        $this->assertSame('Good', $vrj->sides[0]->grade);
        $this->assertSame(5, $vrj->sides[0]->score);
        $this->assertSame(11, $session->acquired());
        $this->assertSame(14, $session->maximum);
        $this->assertEqualsWithDelta(78.5714285714, $session->totalPercent(), 1e-9);
        $this->assertSame(78.6, round($session->totalPercent(), 1));
        $this->assertSame('Very Good', $session->overallGrade());

        // The shape the result actions persist.
        $array = $session->toArray();
        $this->assertSame(11, $array['acquired']);
        $this->assertSame(14, $array['maximum']);
        $this->assertSame('Very Good', $array['overall_grade']);
        $this->assertSame([
            'test_key' => 'sit_and_reach', 'bilateral' => false, 'result' => '35', 'grade' => 'Very Good',
            'score' => 6, 'contribution' => 6, 'score_max' => 7, 'performed' => true, 'flag' => null,
        ], array_intersect_key($array['tests'][0], array_flip(['test_key', 'bilateral', 'result', 'grade', 'score', 'contribution', 'score_max', 'performed', 'flag'])));
        $this->assertSame(1, $array['tests'][0]['sides'][0]['benchmark']['version']);
        $this->assertFalse($array['tests'][0]['sides'][0]['cohort_fallback']);
    }

    public function test_holly_is_graded_through_the_bound_resolver_against_the_adult_cohort(): void
    {
        $this->assertInstanceOf(BenchmarkResolver::class, app(ResolvesBenchmarks::class));

        $side = $this->grade($this->test('sit_and_reach'), '35');

        $this->assertSame($this->cohortId('Male'), $side->benchmark['cohort_id']);
        $this->assertFalse($side->cohortFallback);
    }

    public function test_result_rules_pick_correctly_blanks_are_ignored_zero_is_kept_and_jump_reach_needs_both_parts(): void
    {
        $engine = $this->engine();

        // max / min / single over the VALID trials only.
        $this->assertSame('2.35', $engine->computeResult($this->test('standing_broad_jump'), [2.1, '', null, 'abc', 2.35, 1.9]));
        $this->assertSame('1.85', $engine->computeResult($this->test('sprint_10m'), ['1.92', ' ', 1.85, NAN, INF]));
        $this->assertSame('41', $engine->computeResult($this->test('situp_1min'), [41]));

        // A 0 is a real measurement; a blank is absence.
        $this->assertSame('0', $engine->computeResult($this->test('situp_1min'), [0]));
        $this->assertSame('0', $engine->computeResult($this->test('sit_and_reach'), ['', 0, null]));
        $this->assertSame('-1', $engine->computeResult($this->test('sit_and_reach'), [-3, '', -1]));

        // No valid trial → UNSET.
        $this->assertNull($engine->computeResult($this->test('sit_and_reach'), ['', null, 'n/a']));
        $this->assertNull($engine->computeResult($this->test('situp_1min'), []));

        // jumpReach: jump − reach, exactly; either part missing → UNSET.
        $vrj = $this->test('vertical_reach_jump');
        $this->assertSame('55.2', $engine->computeResult($vrj, ['reach' => 240.5, 'jump' => 295.7]));
        $this->assertSame('55', $engine->computeResult($vrj, [240, 295]));
        $this->assertNull($engine->computeResult($vrj, ['reach' => 240, 'jump' => '']));
        $this->assertNull($engine->computeResult($vrj, ['jump' => 295]));
        $this->assertSame('0', $engine->computeResult($vrj, ['reach' => 0, 'jump' => 0]));

        // An UNSET result is not graded and earns nothing — no flag, it simply was not done.
        $unset = $engine->gradeTest($this->test('situp_1min'), 'Male', 'Open', ['', null]);
        $this->assertFalse($unset->performed);
        $this->assertNull($unset->sides[0]->result);
        $this->assertNull($unset->sides[0]->grade);
        $this->assertSame(0, $unset->sides[0]->score);
        $this->assertNull($unset->flag());
    }

    public function test_more_than_three_decimal_places_is_refused_not_rounded(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->engine()->computeResult($this->test('sprint_10m'), ['1.2345']);
    }

    public function test_grading_matches_the_band_where_lo_le_x_lt_hi_and_never_crosses_gender(): void
    {
        $sit = $this->test('sit_and_reach');
        $tTest = $this->test('t_test_agility');

        // Sit & Reach Male: Very Good [32, 42), Excellent [42, +∞).
        $this->assertSame('Very Good', $this->grade($sit, '32')->grade);
        $this->assertSame('Good', $this->grade($sit, '31.999')->grade);
        $this->assertSame('Very Good', $this->grade($sit, '41.999')->grade);
        $this->assertSame('Excellent', $this->grade($sit, '42')->grade);
        $this->assertSame(7, $this->grade($sit, '42')->score);
        $this->assertSame('Very Poor', $this->grade($sit, '-50')->grade);

        // T-Test (lower is better): Excellent (−∞, 9.01), Very Good [9.01, 9.51).
        $this->assertSame('Excellent', $this->grade($tTest, '9.009')->grade);
        $this->assertSame('Very Good', $this->grade($tTest, '9.01')->grade);
        $this->assertSame('Very Poor', $this->grade($tTest, '11.51')->grade);

        // The cohort decides: the same 35 cm is Very Good for a man, Good for a woman (Good 26–35).
        $this->assertSame('Good', $this->grade($sit, '35', 'Female')->grade);
        $this->assertSame(5, $this->grade($sit, '35', 'female')->score);

        // Gender enum values work too.
        $this->assertSame('Very Good', $this->engine()->grade($sit, Gender::Male, 'Open', 35_000)->grade);
    }

    public function test_hps_grades_yoyo_on_the_adult_table(): void
    {
        $yoyo = $this->test('yoyo_intermittent_recovery');

        // The brief's expected difference from the Hub: 15.4 is Excellent on the Hub's 15-18
        // table, but Good on the adult table HPS uses for everyone.
        $this->assertSame('Good', $this->grade($yoyo, '15.4')->grade);
        $this->assertSame('Excellent', $this->grade($yoyo, '18.1')->grade);
        $this->assertSame('Very Good', $this->grade($yoyo, '18.0')->grade);
    }

    public function test_any_other_age_group_falls_back_to_the_adult_set_and_says_so(): void
    {
        $fallback = $this->grade($this->test('sit_and_reach'), '35', 'Male', '15-18');

        $this->assertSame('Very Good', $fallback->grade);
        $this->assertTrue($fallback->cohortFallback);
        $this->assertSame($this->cohortId('Male'), $fallback->benchmark['cohort_id']);
    }

    public function test_a_gender_with_no_benchmark_is_ungraded_and_flagged_never_guessed(): void
    {
        $none = $this->grade($this->test('sit_and_reach'), '35', 'Non-binary');

        $this->assertNull($none->grade);
        $this->assertSame(0, $none->score);
        $this->assertSame(SideResult::FLAG_NO_BENCHMARK, $none->flag);
        $this->assertNull($none->benchmark);
    }

    public function test_bilateral_tests_grade_each_side_and_contribute_the_average_of_sides_recorded(): void
    {
        $engine = $this->engine();
        $grip = $this->test('hand_grip_dynamometer'); // Male: Good [32, 36) 5, Very Good [36, 45) 6

        $both = $engine->gradeTest($grip, 'Male', 'Open', ['left' => [38, 40, ''], 'right' => [33, '', 34]]);
        $this->assertSame([
            ['L', '40', 'Very Good', 6],
            ['R', '34', 'Good', 5],
        ], array_map(fn (SideResult $side) => [$side->side, $side->resultString(), $side->grade, $side->score], $both->sides));
        $this->assertSame(5.5, $both->contribution());
        $this->assertTrue($both->performed);
        $this->assertNull($both->toArray()['result']); // per side for a bilateral test
        $this->assertSame(5.5, $both->toArray()['contribution']);

        // One side only → that side's score; the other side is kept, ungraded.
        $one = $engine->gradeTest($grip, 'Male', 'Open', ['L' => ['', null], 'R' => [40]]);
        $this->assertSame(6, $one->contribution());
        $this->assertNull($one->sides[0]->result);
        $this->assertSame('Very Good', $one->sides[1]->grade);

        // Neither side → not performed.
        $this->assertFalse($engine->gradeTest($grip, 'Male', 'Open', ['left' => [], 'right' => ['']])->performed);

        // A bilateral test counts ONCE towards the maximum (7), not per side.
        $session = $engine->gradeSession('Male', 'Open', [$this->entry('hand_grip_dynamometer', ['left' => [40], 'right' => [34]])]);
        $this->assertSame(5.5, $session->acquired());
        $this->assertSame(7, $session->maximum);

        // Trials for a bilateral test must be given per side.
        $this->expectException(InvalidArgumentException::class);
        $engine->gradeTest($grip, 'Male', 'Open', [40, 34]);
    }

    public function test_aggregation_counts_only_performed_tests_and_a_sprint_is_out_of_three(): void
    {
        // No benchmark for Sit-up for men: remove its Male set (test-only, bypassing the guards).
        $situp = $this->test('situp_1min');
        $ids = BenchmarkSet::query()->where('test_id', $situp->id)->whereHas('cohort', fn ($q) => $q->where('gender', 'Male'))->pluck('id');
        DB::table('benchmark_bands')->whereIn('benchmark_set_id', $ids)->delete();
        DB::table('benchmark_sets')->whereIn('id', $ids)->delete();

        $session = $this->engine()->gradeSession('Male', 'Open', [
            $this->entry('sit_and_reach', [35]),            // Very Good 6 / 7
            $this->entry('sprint_10m', [1.62, 1.45, '']),   // min 1.45 → Pass 3 / 3
            $this->entry('pushup_1min', ['', null]),        // UNSET: skipped
            $this->entry('situp_1min', [44]),               // no benchmark: skipped, kept for display
        ]);

        $this->assertSame(9, $session->acquired());
        $this->assertSame(10, $session->maximum);
        $this->assertEqualsWithDelta(90.0, $session->totalPercent(), 1e-9);
        $this->assertSame('Very Good', $session->overallGrade()); // exactly 90 is NOT Excellent
        $this->assertSame(2, $session->performedCount());

        $situpResult = $session->tests[3]->toArray();
        $this->assertSame('44', $situpResult['result']);
        $this->assertNull($situpResult['grade']);
        $this->assertSame(0, $situpResult['score']);
        $this->assertFalse($situpResult['performed']);
        $this->assertSame('no_benchmark', $situpResult['flag']);
        $this->assertNull($session->tests[2]->toArray()['flag']);
        $this->assertSame(3, $session->tests[1]->scoreMax);

        // Nothing performed at all → 0%, Poor (no division by zero).
        $empty = $this->engine()->gradeSession('Male', 'Open', [$this->entry('pushup_1min', [])]);
        $this->assertSame(0, $empty->acquired());
        $this->assertSame(0, $empty->maximum);
        $this->assertSame(0.0, $empty->totalPercent());
        $this->assertSame('Poor', $empty->overallGrade());
    }

    public function test_overall_grade_boundaries_are_exact(): void
    {
        $cases = [
            '100' => 'Excellent', '90.01' => 'Excellent', '90.001' => 'Excellent', '90.0' => 'Very Good', '90' => 'Very Good',
            '74.0' => 'Very Good', '73.99' => 'Good', '58' => 'Good', '57.99' => 'Average', '42' => 'Average',
            '41.99' => 'Below Average', '26.0' => 'Below Average', '25.99' => 'Poor', '0' => 'Poor',
        ];

        foreach ($cases as $percent => $expected) {
            $this->assertSame($expected, OverallGrade::forPercent((string) $percent), "{$percent}%");
        }

        // From the exact fraction — 29 / 50 is exactly 58% (Good), though in floats it is
        // 57.99999999999999 (which a naive comparison would grade Average).
        $this->assertLessThan(58.0, 29 / 50 * 100);
        $this->assertSame('Good', OverallGrade::forFraction(29, 50));
        $this->assertSame('Very Good', OverallGrade::forFraction(63, 70));
        $this->assertSame('Excellent', OverallGrade::forFraction(64, 70));
        $this->assertSame('Very Good', OverallGrade::forFraction(37, 50)); // 74%
        $this->assertSame('Poor', OverallGrade::forFraction(0, 0));

        // The labels are the overall_6 scale's bands.
        $overall = GradingScale::query()->where('key', GradingScale::OVERALL)->with('bands')->firstOrFail();
        $this->assertSame(OverallGrade::LABELS, $overall->bands->pluck('label')->all());
    }

    public function test_the_engine_is_deterministic_writes_nothing_and_needs_no_request_state(): void
    {
        $this->assertFalse(Auth::check());

        $entries = [
            $this->entry('sit_and_reach', [35]),
            $this->entry('vertical_reach_jump', ['reach' => 240, 'jump' => 295]),
            $this->entry('hand_grip_dynamometer', ['left' => [40], 'right' => [34]]),
            $this->entry('ergo_rower_500m', [1.45]),
        ];

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $this->engine()->gradeSession('Male', 'Open', $entries)->toArray();
        $second = $this->engine()->gradeSession('Male', 'Open', $entries)->toArray();

        $statements = array_map(fn (array $query) => strtolower(ltrim($query['query'])), DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($second, $first);
        $this->assertNotEmpty($statements);
        $this->assertTrue(collect($statements)->every(fn (string $sql) => str_starts_with($sql, 'select')));
    }

    public function test_the_engine_grades_against_benchmarks_held_in_memory_touching_no_database(): void
    {
        // An in-memory test, scale and set (with a deliberate hole) — nothing saved anywhere.
        $scale = (new GradingScale)->forceFill(['key' => 'mem_3', 'score_max' => 3]);
        $test = (new TestDefinition)->forceFill(['id' => 900, 'key' => 'mem_jump', 'result_rule' => 'max', 'direction' => 'higherIsBetter', 'bilateral' => false, 'trial_kind' => 'repeated']);
        $test->setRelation('gradingScale', $scale);

        $set = (new BenchmarkSet)->forceFill(['id' => 901, 'test_id' => 900, 'cohort_id' => 902, 'version' => 4]);
        $set->setRelation('bands', collect([
            (new BenchmarkBand)->forceFill(['label' => 'Low', 'score' => 1, 'lo' => null, 'hi' => '10']),
            (new BenchmarkBand)->forceFill(['label' => 'High', 'score' => 3, 'lo' => '20', 'hi' => null]),
        ]));

        $resolver = new class($set) implements ResolvesBenchmarks
        {
            public function __construct(private BenchmarkSet $set) {}

            public function resolveBenchmarkSet(TestDefinition|int $test, Gender|string $gender, string $ageGroup): BenchmarkResolution
            {
                $gender = $gender instanceof Gender ? $gender->value : $gender;

                return new BenchmarkResolution(strcasecmp($gender, 'Male') === 0 ? $this->set : null, false, $gender, $ageGroup);
            }
        };

        $engine = new GradingEngine($resolver, new ResultCalculator);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $session = $engine->gradeSession('Male', 'Open', [
            ['test' => $test, 'trials' => [25]],  // High 3
            ['test' => $test, 'trials' => [15]],  // in the hole → out_of_range, not counted
        ]);

        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame('High', $session->tests[0]->sides[0]->grade);
        $this->assertSame(['benchmark_set_id' => 901, 'test_id' => 900, 'cohort_id' => 902, 'version' => 4], $session->tests[0]->sides[0]->benchmark);
        $this->assertSame(SideResult::FLAG_OUT_OF_RANGE, $session->tests[1]->sides[0]->flag);
        $this->assertSame(0, $session->tests[1]->sides[0]->score);
        $this->assertSame('out_of_range', $session->tests[1]->flag());
        $this->assertSame(3, $session->acquired());
        $this->assertSame(3, $session->maximum);
        $this->assertSame('Excellent', $session->overallGrade());
    }
}
