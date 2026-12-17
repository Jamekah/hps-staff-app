<?php

namespace Tests\Feature\Testing;

use App\Enums\BenchmarkStatus;
use App\Enums\Gender;
use App\Grading\BenchmarkResolution;
use App\Grading\BenchmarkResolver;
use App\Grading\BenchmarkSetValidator;
use App\Grading\BenchmarkSetWriter;
use App\Models\BenchmarkBand;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * Versioned benchmark sets, the benchmark validator and cohort resolution (ported from the
 * Hub's E3 suite). Representative fixtures on an EMPTY benchmark catalogue — the seeded adult
 * battery is cleared first and tested in HpsBenchmarkSeedTest. Publishing goes through the
 * validator and the copy-on-write writer, as the benchmark editor (step 5) will.
 */
class BenchmarkSetsTest extends TestCase
{
    use RefreshDatabase;

    private const STANDARD_LABELS = ['Very Poor', 'Poor', 'Below Average', 'Average', 'Good', 'Very Good', 'Excellent'];

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('benchmark_bands')->delete();
        DB::table('benchmark_sets')->delete();
    }

    private function test(string $key): TestDefinition
    {
        return TestDefinition::query()->where('key', $key)->firstOrFail();
    }

    private function cohort(string $gender): Cohort
    {
        return Cohort::query()->where('gender', $gender)->where('age_group', 'Open')->firstOrFail();
    }

    /**
     * Contiguous bands up the measurement axis from shared cut points.
     *
     * @param  list<string>  $labels  lowest values first
     * @param  list<int>  $scores
     * @param  list<int|float|string>  $cuts
     * @return list<array{label: string, score: int, lo: int|float|string|null, hi: int|float|string|null}>
     */
    private function bandsFromCuts(array $labels, array $scores, array $cuts): array
    {
        $bands = [];

        foreach ($labels as $i => $label) {
            $bands[] = [
                'label' => $label,
                'score' => $scores[$i],
                'lo' => $i === 0 ? null : $cuts[$i - 1],
                'hi' => $i === count($labels) - 1 ? null : $cuts[$i],
            ];
        }

        return $bands;
    }

    /** standard_7 for a higher-is-better test: worst grades at the lowest results. */
    private function higherBands(array $cuts = [10, 20, 30, 40, 50, 60]): array
    {
        return $this->bandsFromCuts(self::STANDARD_LABELS, [1, 2, 3, 4, 5, 6, 7], $cuts);
    }

    /** standard_7 for a lower-is-better test (e.g. the ergo rower): best grades at the lowest times. */
    private function lowerBands(array $cuts = [90, 95, 100, 105, 110, 115]): array
    {
        return $this->bandsFromCuts(array_reverse(self::STANDARD_LABELS), [7, 6, 5, 4, 3, 2, 1], $cuts);
    }

    /** sprint_3 for a sprint (lower is better): Pass under the first cut. */
    private function sprintBands(array $cuts = [1.9, 2.1]): array
    {
        return $this->bandsFromCuts(['Pass', 'Acceptable', 'Poor'], [3, 2, 1], $cuts);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(string $testKey, Cohort $cohort, array $bands, array $extra = []): array
    {
        return ['test_id' => $this->test($testKey)->id, 'cohort_id' => $cohort->id, 'bands' => $bands, ...$extra];
    }

    /**
     * @return array<string, list<string>>
     */
    private function errors(array $input): array
    {
        try {
            app(BenchmarkSetValidator::class)->validate($input);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    /** Validate, then publish copy-on-write over the active set (as the editor will). */
    private function publish(string $testKey, Cohort $cohort, array $bands, ?string $note = null, ?User $by = null): BenchmarkSet
    {
        $data = app(BenchmarkSetValidator::class)->validate($this->input($testKey, $cohort, $bands, ['note' => $note]));
        $current = BenchmarkSet::query()->active()->where('test_id', $data['test']->id)->where('cohort_id', $cohort->id)->first();

        return app(BenchmarkSetWriter::class)->write($data['test'], $data['cohort'], $data['scale'], $data['bands'],
            current: $current, note: $data['note'], createdBy: $by?->id);
    }

    private function retire(BenchmarkSet $set): void
    {
        $set->forceFill(['status' => BenchmarkStatus::Superseded, 'superseded_at' => now()])->save();
    }

    public function test_the_validator_passes_contiguous_exhaustive_correctly_labelled_sets_in_both_directions(): void
    {
        $male = $this->cohort('Male');

        $this->assertSame([], $this->errors($this->input('standing_broad_jump', $male, $this->higherBands())));
        $this->assertSame([], $this->errors($this->input('ergo_rower_500m', $male, $this->lowerBands())));
        $this->assertSame([], $this->errors($this->input('sprint_10m', $male, $this->sprintBands())));

        // The validated set is ordered up the axis with canonical bounds, whatever the input order.
        $data = app(BenchmarkSetValidator::class)->validate($this->input('sprint_10m', $male, array_reverse($this->sprintBands(['1.900', 2.1]))));

        $this->assertSame([
            ['label' => 'Pass', 'score' => 3, 'lo' => null, 'hi' => '1.9', 'position' => 1],
            ['label' => 'Acceptable', 'score' => 2, 'lo' => '1.9', 'hi' => '2.1', 'position' => 2],
            ['label' => 'Poor', 'score' => 1, 'lo' => '2.1', 'hi' => null, 'position' => 3],
        ], $data['bands']);
        $this->assertSame('sprint_3', $data['scale']->key);
    }

    public function test_a_gapped_or_overlapping_set_is_rejected_naming_the_bands_and_the_rule(): void
    {
        $male = $this->cohort('Male');

        $gapped = $this->higherBands();
        $gapped[3]['lo'] = 31;

        $overlapping = $this->higherBands();
        $overlapping[3]['lo'] = 29.5;

        $inverted = $this->higherBands();
        $inverted[4]['hi'] = 40;

        $this->assertContains(
            'Gap between “Below Average” (to 30) and “Average” (from 31): results from 30 up to 31 would match no band.',
            $this->errors($this->input('standing_broad_jump', $male, $gapped))['bands'],
        );
        $this->assertContains(
            'Overlap: “Below Average” (to 30) runs past the start of “Average” (from 29.5). Each band must end exactly where the next begins.',
            $this->errors($this->input('standing_broad_jump', $male, $overlapping))['bands'],
        );
        $this->assertStringContainsString(
            '“Good”: From (40) must be less than To (40).',
            implode(' ', $this->errors($this->input('standing_broad_jump', $male, $inverted))['bands']),
        );

        // A tiny gap is still a gap: bounds compare exactly, to the thousandth.
        $tiny = $this->higherBands();
        $tiny[3]['lo'] = '30.001';
        $this->assertStringStartsWith('Gap between “Below Average”', $this->errors($this->input('standing_broad_jump', $male, $tiny))['bands'][0]);

        // …and equal bounds written differently are equal.
        $same = $this->higherBands();
        $same[2]['hi'] = '30.000';
        $same[3]['lo'] = 30;
        $this->assertSame([], $this->errors($this->input('standing_broad_jump', $male, $same)));
    }

    public function test_the_set_must_be_exhaustive_and_bounds_at_most_three_decimal_places(): void
    {
        $male = $this->cohort('Male');

        $closedBelow = $this->higherBands();
        $closedBelow[0]['lo'] = 0;

        $closedAbove = $this->higherBands();
        $closedAbove[6]['hi'] = 100;

        $twoOpenBelow = $this->higherBands();
        $twoOpenBelow[1]['lo'] = null;

        $this->assertSame(
            ['The lowest band, “Very Poor”, must be open below: leave its From blank so every result under 0 is graded.'],
            $this->errors($this->input('standing_broad_jump', $male, $closedBelow))['bands'],
        );
        $this->assertSame(
            ['The highest band, “Excellent”, must be open above: leave its To blank so every result from 100 up is graded.'],
            $this->errors($this->input('standing_broad_jump', $male, $closedAbove))['bands'],
        );
        $this->assertSame(
            'Only the lowest band may be open below (blank From), but “Very Poor”, “Poor” all are.',
            $this->errors($this->input('standing_broad_jump', $male, $twoOpenBelow))['bands'][0],
        );

        $tooPrecise = $this->higherBands();
        $tooPrecise[1]['hi'] = '20.0005';
        $tooPrecise[2]['lo'] = 'twenty';

        $errors = $this->errors($this->input('standing_broad_jump', $male, $tooPrecise));
        $this->assertArrayHasKey('bands.1.hi', $errors);
        $this->assertArrayHasKey('bands.2.lo', $errors);
    }

    public function test_band_labels_must_be_exactly_the_scales_each_once_with_the_scales_score(): void
    {
        $male = $this->cohort('Male');

        $unknown = $this->higherBands();
        $unknown[6]['label'] = 'Superb';

        $missing = array_slice($this->higherBands(), 0, 6);
        $missing[5]['hi'] = null;

        $duplicate = $this->higherBands();
        $duplicate[5]['label'] = 'Excellent';
        $duplicate[5]['score'] = 7;

        $wrongScore = $this->higherBands();
        $wrongScore[4]['score'] = 4;

        $this->assertSame(
            '“Superb” is not a band of “standard_7” (its bands are Very Poor, Poor, Below Average, Average, Good, Very Good, Excellent).',
            $this->errors($this->input('standing_broad_jump', $male, $unknown))['bands'][0],
        );
        $this->assertSame(
            ['“Excellent” is missing: every band of “standard_7” needs a range.'],
            $this->errors($this->input('standing_broad_jump', $male, $missing))['bands'],
        );
        $this->assertSame(
            '“Excellent” appears more than once: each band of “standard_7” is used exactly once.',
            $this->errors($this->input('standing_broad_jump', $male, $duplicate))['bands'][0],
        );
        $this->assertSame(
            ['“Good” must score 5 (its score in “standard_7”), not 4.'],
            $this->errors($this->input('standing_broad_jump', $male, $wrongScore))['bands'],
        );
        // A sprint is graded on sprint_3's own labels, not the master vocabulary.
        $this->assertStringStartsWith(
            '“Very Poor” is not a band of “sprint_3”',
            $this->errors($this->input('sprint_10m', $male, $this->higherBands()))['bands'][0],
        );
    }

    public function test_the_set_must_use_its_tests_scale_and_inverted_bands_are_caught_by_direction(): void
    {
        $male = $this->cohort('Male');
        $sprintScaleId = (int) GradingScale::query()->where('key', GradingScale::SPRINT)->value('id');

        $this->assertSame(
            ['A benchmark set uses its test’s grading scale (“standard_7”), not another one.'],
            $this->errors($this->input('standing_broad_jump', $male, $this->higherBands(), ['scale_id' => $sprintScaleId]))['scale_id'],
        );

        // Higher-is-better bands on a lower-is-better test: a faster row time would score LESS.
        $errors = $this->errors($this->input('ergo_rower_500m', $male, $this->higherBands([90, 95, 100, 105, 110, 115])))['bands'];
        $this->assertSame('Inverted bands: “Poor” (score 2) sits above “Very Poor” (score 1), but this test is lower-is-better, so scores must fall as results rise.', $errors[0]);
        $this->assertCount(6, $errors);

        // And the reverse: sprint-style ordering on a jump.
        $this->assertSame(
            'Inverted bands: “Very Good” (score 6) sits above “Excellent” (score 7), but this test is higher-is-better, so scores must rise as results rise.',
            $this->errors($this->input('standing_broad_jump', $male, $this->lowerBands()))['bands'][0],
        );
    }

    public function test_editing_a_benchmark_creates_a_new_version_and_leaves_the_prior_version_intact(): void
    {
        $male = $this->cohort('Male');
        $owner = User::factory()->superAdmin()->create();

        $v1 = $this->publish('standing_broad_jump', $male, $this->higherBands(), 'Initial');
        $v2 = $this->publish('standing_broad_jump', $male, $this->higherBands([11, 21, 31, 41, 51, 61]), 'Raised every cut by 1', $owner);

        $v1->refresh()->load('bands');

        $this->assertSame(1, $v1->version);
        $this->assertSame(BenchmarkStatus::Superseded, $v1->status);
        $this->assertNotNull($v1->superseded_at);
        $this->assertSame('Initial', $v1->note);
        $this->assertSame(['label' => 'Poor', 'score' => 2, 'lo' => '10', 'hi' => '20'], $v1->bandsArray()[1]);
        $this->assertSame(2, $v2->version);
        $this->assertTrue($v2->isActive());
        $this->assertSame($owner->id, $v2->created_by);
        $this->assertSame(['label' => 'Poor', 'score' => 2, 'lo' => '11', 'hi' => '21'], $v2->bandsArray()[1]);
        $this->assertSame(2, BenchmarkSet::query()->count());
        $this->assertSame(14, BenchmarkBand::query()->count());

        // A third version after retiring still counts on: versions are never reused.
        $this->retire($v2);
        $v3 = $this->publish('standing_broad_jump', $male, $this->higherBands());
        $this->assertSame(3, $v3->version);

        // Each test × cohort versions independently.
        $this->assertSame(1, $this->publish('standing_broad_jump', $this->cohort('Female'), $this->higherBands())->version);
    }

    public function test_sets_and_bands_are_never_edited_in_place_or_deleted(): void
    {
        $male = $this->cohort('Male');

        $v1 = $this->publish('standing_broad_jump', $male, $this->higherBands());
        $this->publish('standing_broad_jump', $male, $this->higherBands([11, 21, 31, 41, 51, 61]));
        $v1->refresh();

        $refused = [
            'rewrite a note' => fn () => $v1->refresh()->forceFill(['note' => 'rewritten'])->save(),
            'reactivate' => fn () => $v1->refresh()->forceFill(['status' => BenchmarkStatus::Active])->save(),
            'delete a set' => fn () => $v1->refresh()->delete(),
            'edit a band' => fn () => $v1->bands()->first()->forceFill(['lo' => 9])->save(),
            'delete a band' => fn () => $v1->bands()->first()->delete(),
            'edit the active set' => fn () => BenchmarkSet::query()->active()->firstOrFail()->forceFill(['note' => 'edited'])->save(),
        ];

        foreach ($refused as $what => $attempt) {
            try {
                $attempt();
                $this->fail("Allowed to {$what}.");
            } catch (LogicException) {
                // Refused, as it should be.
            }
        }

        $this->assertNull($v1->refresh()->note);
        $this->assertSame(2, BenchmarkSet::query()->count());
    }

    public function test_the_database_allows_only_one_active_set_per_test_and_cohort(): void
    {
        $v1 = $this->publish('standing_broad_jump', $this->cohort('Male'), $this->higherBands());

        $this->expectException(QueryException::class);

        (new BenchmarkSet)->forceFill([
            'test_id' => $v1->test_id,
            'cohort_id' => $v1->cohort_id,
            'scale_id' => $v1->scale_id,
            'version' => 99,
            'status' => BenchmarkStatus::Active,
            'created_at' => now(),
        ])->save();
    }

    public function test_resolution_exact_then_the_genders_adult_set_then_ungraded_never_across_gender(): void
    {
        $resolver = app(BenchmarkResolver::class);
        $jump = $this->test('standing_broad_jump');

        // Nothing published: ungraded and flagged, never guessed.
        $none = $resolver->resolveBenchmarkSet($jump, 'Male', 'Open');
        $this->assertFalse($none->isGraded());
        $this->assertNull($none->set);
        $this->assertSame(BenchmarkResolution::FLAG_NO_BENCHMARK, $none->flag());
        $this->assertNull($none->stamp());
        $this->assertSame(['grade' => null, 'score' => 0, 'flag' => 'no_benchmark'], $none->ungradedOutcome());

        // Only Male: men resolve to it exactly (letter case does not matter); women are NOT graded against it.
        $male = $this->publish('standing_broad_jump', $this->cohort('Male'), $this->higherBands());

        $exact = $resolver->resolveBenchmarkSet($jump->id, Gender::Male, 'Open');
        $this->assertSame($male->id, $exact->set?->id);
        $this->assertFalse($exact->usedFallback);
        $this->assertNull($exact->flag());
        $this->assertSame(['benchmark_set_id' => $male->id, 'test_id' => $jump->id, 'cohort_id' => $male->cohort_id, 'version' => 1], $exact->stamp());
        $this->assertTrue($exact->set?->relationLoaded('bands'));
        $this->assertSame($male->id, $resolver->resolveBenchmarkSet($jump, 'MALE', 'open')->set?->id);
        $this->assertSame($male->id, $resolver->resolveForCohort($jump, $this->cohort('Male'))->set?->id);

        $this->assertNull($resolver->resolveBenchmarkSet($jump, Gender::Female, 'Open')->set);

        // An age group with no set of its own falls back to the gender's adult set, flagged.
        $fallback = $resolver->resolveBenchmarkSet($jump, 'Male', 'U16');
        $this->assertSame($male->id, $fallback->set?->id);
        $this->assertTrue($fallback->usedFallback);
        $this->assertSame(BenchmarkResolution::FLAG_COHORT_FALLBACK, $fallback->flag());
        $this->assertNull($resolver->resolveBenchmarkSet($jump, 'Female', 'U16')->set);

        // A new version is picked up; a superseded one never is.
        $v2 = $this->publish('standing_broad_jump', $this->cohort('Male'), $this->higherBands([11, 21, 31, 41, 51, 61]));
        $this->assertSame(2, $resolver->resolveBenchmarkSet($jump, 'Male', 'Open')->stamp()['version']);

        $this->retire($v2);
        $this->assertSame(BenchmarkResolution::FLAG_NO_BENCHMARK, $resolver->resolveBenchmarkSet($jump, 'Male', 'Open')->flag());
    }

    public function test_catalogue_tables_carry_no_organisation_column(): void
    {
        foreach (['cohorts', 'benchmark_sets', 'benchmark_bands', 'test_definitions', 'grading_scales', 'grade_vocabulary'] as $table) {
            $this->assertNotContains('organisation_id', \Illuminate\Support\Facades\Schema::getColumnListing($table), $table);
        }
    }
}
