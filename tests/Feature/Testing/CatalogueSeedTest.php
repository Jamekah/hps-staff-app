<?php

namespace Tests\Feature\Testing;

use App\Enums\GradingScaleType;
use App\Enums\ResultRule;
use App\Enums\TrialKind;
use App\Grading\GradingScaleValidator;
use App\Grading\TestDefinitionValidator;
use App\Models\GradeVocabularyTier;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * The fixed catalogue the migrations insert — grade vocabulary, grading scales and the 18-test
 * battery — and the scale and test validators (ported from the Hub's E1/E2 suites).
 */
class CatalogueSeedTest extends TestCase
{
    use RefreshDatabase;

    private function scaleId(string $key): int
    {
        return (int) GradingScale::query()->where('key', $key)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int|string|null}>  $bands  [label, score]
     * @return array<string, mixed>
     */
    private function scaleInput(string $key, string $type, ?int $scoreMax, array $bands): array
    {
        return [
            'key' => $key,
            'name' => ucfirst(str_replace('_', ' ', $key)),
            'type' => $type,
            'score_max' => $scoreMax,
            'active' => true,
            'bands' => array_map(fn (array $band) => ['label' => $band[0], 'score' => $band[1]], $bands),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function scaleErrors(array $input): array
    {
        try {
            app(GradingScaleValidator::class)->validate($input);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    private function standardBands(): array
    {
        return [['Very Poor', 1], ['Poor', 2], ['Below Average', 3], ['Average', 4], ['Good', 5], ['Very Good', 6], ['Excellent', 7]];
    }

    /**
     * A valid definition in the validator's input shape, with overrides.
     *
     * @return array<string, mixed>
     */
    private function testInput(array $overrides = []): array
    {
        return [
            'key' => 'beep_test',
            'name' => 'Beep Test',
            'unit' => 'level',
            'trial_kind' => 'repeated',
            'trial_count' => 2,
            'trial_fields' => null,
            'result_rule' => 'max',
            'direction' => 'higherIsBetter',
            'bilateral' => false,
            'grading_scale_id' => $this->scaleId('standard_7'),
            'category' => 'Endurance',
            'active' => true,
            ...$overrides,
        ];
    }

    /** A stored test in the validator's input shape (the Hub's TestCatalogue::inputFor). */
    private function inputFor(TestDefinition $test): array
    {
        return [
            'key' => $test->key,
            'name' => $test->name,
            'unit' => $test->unit,
            'trial_kind' => $test->trial_kind->value,
            'trial_count' => $test->trial_count,
            'trial_fields' => $test->trial_fields,
            'result_rule' => $test->result_rule->value,
            'direction' => $test->direction->value,
            'bilateral' => $test->bilateral,
            'grading_scale_id' => $test->grading_scale_id,
            'category' => $test->category,
            'active' => $test->active,
            'notes' => $test->notes,
            'description' => $test->description,
            'instructions' => $test->instructions,
            'video_tutorial_url' => $test->video_tutorial_url,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function testErrors(array $input, ?TestDefinition $existing = null): array
    {
        try {
            app(TestDefinitionValidator::class)->validate($input, $existing);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    public function test_the_7_vocabulary_tiers_and_3_scales_seed_with_exact_values_and_colours(): void
    {
        $this->assertSame([
            [1, 'Very Poor', '#922b21', true, true],
            [2, 'Poor', '#e74c3c', true, true],
            [3, 'Below Average', '#e67e22', true, true],
            [4, 'Average', '#f39c12', true, true],
            [5, 'Good', '#58d68d', true, true],
            [6, 'Very Good', '#27ae60', true, true],
            [7, 'Excellent', '#1a7a4a', true, true],
        ], GradeVocabularyTier::query()->ordered()->get()->map(fn (GradeVocabularyTier $tier) => [$tier->ordinal, $tier->label, $tier->colour, $tier->active, $tier->is_system])->all());

        $scales = GradingScale::query()->with('bands')->orderBy('key')->get()->keyBy('key');
        $this->assertSame(['overall_6', 'sprint_3', 'standard_7'], $scales->keys()->all());

        $standard = $scales['standard_7'];
        $this->assertSame(GradingScaleType::MasterOrdinal, $standard->type);
        $this->assertSame(7, $standard->score_max);
        $this->assertTrue($standard->active && $standard->is_system);
        $this->assertSame([
            [1, 'Very Poor', 1], [2, 'Poor', 2], [3, 'Below Average', 3], [4, 'Average', 4], [5, 'Good', 5], [6, 'Very Good', 6], [7, 'Excellent', 7],
        ], $standard->bands->map(fn ($band) => [$band->position, $band->label, $band->score])->all());

        $sprint = $scales['sprint_3'];
        $this->assertSame(GradingScaleType::Qualitative, $sprint->type);
        $this->assertSame(3, $sprint->score_max);
        $this->assertSame([['label' => 'Poor', 'score' => 1], ['label' => 'Acceptable', 'score' => 2], ['label' => 'Pass', 'score' => 3]], $sprint->bandsArray());

        // overall_6 classifies Total %: label-only, no points, no "Very Poor".
        $overall = $scales['overall_6'];
        $this->assertSame(GradingScaleType::MasterOrdinal, $overall->type);
        $this->assertNull($overall->score_max);
        $this->assertSame([
            [1, 'Poor', null], [2, 'Below Average', null], [3, 'Average', null], [4, 'Good', null], [5, 'Very Good', null], [6, 'Excellent', null],
        ], $overall->bands->map(fn ($band) => [$band->position, $band->label, $band->score])->all());

        foreach ($scales as $scale) {
            $this->assertSame([], app(GradingScaleValidator::class)->bandErrors($scale->type, $scale->score_max, $scale->bandsArray()), $scale->key);
        }
    }

    public function test_scale_validator_rules(): void
    {
        // A master_ordinal scale with a label outside the vocabulary is rejected; qualitative accepts its own.
        $errors = $this->scaleErrors($this->scaleInput('sprint_master', 'master_ordinal', 3, [['Poor', 1], ['Acceptable', 2], ['Pass', 3]]));
        $this->assertArrayHasKey('bands.1.label', $errors);
        $this->assertArrayHasKey('bands.2.label', $errors);
        $this->assertStringContainsString('“Acceptable” is not in the grade vocabulary', $errors['bands.1.label'][0]);
        $this->assertArrayNotHasKey('bands.0.label', $errors);
        $this->assertSame([], $this->scaleErrors($this->scaleInput('sprint_copy', 'qualitative', 3, [['Poor', 1], ['Acceptable', 2], ['Pass', 3]])));
        $this->assertArrayHasKey('bands.1.label', $this->scaleErrors($this->scaleInput('backwards', 'master_ordinal', 2, [['Good', 1], ['Poor', 2]])));

        // Duplicate labels (any case) or scores; out of range; missing; falling.
        $this->assertArrayHasKey('bands.1.label', $this->scaleErrors($this->scaleInput('dupe_labels', 'qualitative', 3, [['Poor', 1], ['poor', 2], ['Pass', 3]])));
        $this->assertArrayHasKey('bands.1.score', $this->scaleErrors($this->scaleInput('dupe_scores', 'qualitative', 3, [['Poor', 1], ['Acceptable', 1], ['Pass', 3]])));

        $bands = $this->standardBands();
        $bands[6][1] = 8;
        $errors = $this->scaleErrors($this->scaleInput('standard_copy', 'master_ordinal', 7, $bands));
        $this->assertStringContainsString('from 1 to 7', $errors['bands.6.score'][0]);

        $errors = $this->scaleErrors($this->scaleInput('missing', 'qualitative', 3, [['A', 1], ['B', null], ['C', '2.5']]));
        $this->assertArrayHasKey('bands.1.score', $errors);
        $this->assertArrayHasKey('bands.2.score', $errors);
        $this->assertArrayHasKey('bands.1.score', $this->scaleErrors($this->scaleInput('falling', 'qualitative', 3, [['A', 3], ['B', 2], ['C', 1]])));

        // A label-only scale: accepted without scores, rejected with one.
        $labelOnly = [['Poor', null], ['Below Average', null], ['Average', null], ['Good', null], ['Very Good', null], ['Excellent', null]];
        $this->assertSame([], $this->scaleErrors($this->scaleInput('overall_copy', 'master_ordinal', null, $labelOnly)));
        $labelOnly[2][1] = 3;
        $this->assertArrayHasKey('bands.2.score', $this->scaleErrors($this->scaleInput('overall_scored', 'master_ordinal', null, $labelOnly)));

        // Scale-level rules: unique key, at least two bands, known type.
        $this->assertArrayHasKey('key', $this->scaleErrors($this->scaleInput('standard_7', 'master_ordinal', 7, $this->standardBands())));
        $this->assertArrayHasKey('bands', $this->scaleErrors($this->scaleInput('one_band', 'qualitative', null, [['Only', null]])));
        $this->assertArrayHasKey('type', $this->scaleErrors($this->scaleInput('weird', 'percentile', null, [['A', null], ['B', null]])));
    }

    public function test_the_18_test_battery_seeds_with_exactly_the_configured_structure_and_empty_guidance(): void
    {
        $expected = [
            ['sit_and_reach', 'Sit & Reach', 'cm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Flexibility'],
            ['vertical_reach_jump', 'Vertical Reach Jump', 'cm', 'composite', null, ['reach', 'jump'], 'jumpReach', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['situp_1min', 'Sit-up 1 Min Rep Max', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['pushup_1min', 'Push-up 1 Min Rep Max', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['t_test_agility', 'T-Test Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['pro_agility', 'Pro-Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['five_0_five_agility', '5-0-5 Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['bench_barbell_hang_pull', 'Bench Barbell Hang-Pull', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['single_leg_jump', 'Single Leg Jump', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Power'],
            ['standing_broad_jump', 'Standing Broad Jump', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['med_ball_overhead_throw', 'Med Ball Overhead Throw', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['med_ball_side_throws', 'Med Ball Side Throws', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Power'],
            ['sprint_5m', '5m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['sprint_10m', '10m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['sprint_20m', '20m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['hand_grip_dynamometer', 'Hand Grip Dynamometer', 'kg', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Strength'],
            ['yoyo_intermittent_recovery', 'Yoyo Intermittent Recovery', 'level', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Endurance'],
            ['ergo_rower_500m', '500m Ergo Rower', 'min', 'single', null, null, 'single', 'lowerIsBetter', false, 'standard_7', 'Endurance'],
        ];

        $this->assertSame($expected, TestDefinition::query()->with('gradingScale')->orderBy('id')->get()->map(fn (TestDefinition $test) => [
            $test->key, $test->name, $test->unit, $test->trial_kind->value, $test->trial_count, $test->trial_fields,
            $test->result_rule->value, $test->direction->value, $test->bilateral, $test->gradingScale->key, $test->category,
        ])->all());

        $tests = TestDefinition::query()->get();
        $this->assertCount(18, $tests);
        $this->assertTrue($tests->every(fn (TestDefinition $test) => $test->is_system && $test->active));
        $this->assertTrue($tests->every(fn (TestDefinition $test) => $test->description === null && $test->instructions === null
            && $test->sample_image_path === null && $test->video_tutorial_url === null && $test->notes === null));

        foreach ($tests as $test) {
            $this->assertSame([], $this->testErrors($this->inputFor($test), $test), $test->key);
        }
    }

    public function test_result_rules_must_suit_the_trials(): void
    {
        $vrj = TestDefinition::query()->where('key', 'vertical_reach_jump')->firstOrFail();
        $this->assertSame(TrialKind::Composite, $vrj->trial_kind);
        $this->assertSame(ResultRule::JumpReach, $vrj->result_rule);
        $this->assertSame([], $this->testErrors(['key' => 'jr', 'trial_kind' => 'composite', 'trial_count' => null, 'trial_fields' => [' Reach', 'jump '], 'result_rule' => 'jumpReach'] + $this->testInput()));

        $this->assertArrayHasKey('result_rule', $this->testErrors($this->testInput(['result_rule' => 'jumpReach'])));
        $this->assertArrayHasKey('trial_fields', $this->testErrors($this->testInput(['trial_kind' => 'composite', 'trial_count' => null, 'trial_fields' => ['jump', 'reach'], 'result_rule' => 'jumpReach'])));
        $this->assertArrayHasKey('result_rule', $this->testErrors($this->testInput(['result_rule' => 'single', 'trial_kind' => 'repeated', 'trial_count' => 3])));
        $this->assertSame([], $this->testErrors($this->testInput(['result_rule' => 'single', 'trial_kind' => 'single', 'trial_count' => null])));
        $this->assertArrayHasKey('trial_count', $this->testErrors($this->testInput(['trial_count' => 0])));
        $this->assertSame([], $this->testErrors($this->testInput(['trial_count' => 1])));
        $this->assertArrayHasKey('key', $this->testErrors($this->testInput(['key' => 'sit_and_reach']))); // taken

        // A test must use an existing scale that awards points: overall_6 only classifies Total %.
        $this->assertArrayHasKey('grading_scale_id', $this->testErrors($this->testInput(['grading_scale_id' => 99999])));
        $this->assertArrayHasKey('grading_scale_id', $this->testErrors($this->testInput(['grading_scale_id' => $this->scaleId('overall_6')])));
    }

    public function test_system_catalogue_rows_are_never_hard_deleted(): void
    {
        $refused = [
            'a system tier' => fn () => GradeVocabularyTier::query()->firstOrFail()->delete(),
            'a system scale' => fn () => GradingScale::query()->where('key', 'standard_7')->firstOrFail()->delete(),
            'a system test' => fn () => TestDefinition::query()->firstOrFail()->delete(),
            'a system cohort' => fn () => \App\Models\Cohort::query()->firstOrFail()->delete(),
        ];

        foreach ($refused as $what => $attempt) {
            try {
                $attempt();
                $this->fail("Deleted {$what}.");
            } catch (LogicException) {
                // Refused.
            }
        }

        $this->assertSame(7, DB::table('grade_vocabulary')->count());
        $this->assertSame(3, DB::table('grading_scales')->count());
        $this->assertSame(18, DB::table('test_definitions')->count());
        $this->assertSame(2, DB::table('cohorts')->count());
    }
}
