<?php

namespace Tests\Feature\Testing;

use App\Grading\BenchmarkSetValidator;
use App\Grading\Engine\GradingEngine;
use App\Models\BenchmarkSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every band boundary of every seeded adult set, checked on both sides through the real
 * grading engine: a result exactly on a cut belongs to the band above it on the measurement
 * axis (lo ≤ x < hi), and one thousandth below it to the band beneath. Results are recorded
 * to at most 3 decimal places, so one thousandth is the smallest step a result can take.
 */
class BenchmarkBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_band_boundary_in_all_36_sets_grades_correctly_on_both_sides(): void
    {
        $engine = app(GradingEngine::class);
        $sets = BenchmarkSet::query()->active()->with(['bands', 'test.gradingScale.bands', 'cohort'])->get();

        $this->assertCount(36, $sets);

        $checked = 0;

        foreach ($sets as $set) {
            $bands = $set->bandsArray(); // lowest values first
            $test = $set->test;
            $gender = $set->cohort->gender;
            $name = "{$test->key} · {$gender}";

            for ($i = 0; $i < count($bands) - 1; $i++) {
                $below = $bands[$i];
                $above = $bands[$i + 1];
                $cut = BenchmarkSetValidator::toThousandths($above['lo']);

                $this->assertSame($cut, BenchmarkSetValidator::toThousandths($below['hi']), "{$name}: bands meet");

                $on = $engine->grade($test, $gender, 'Open', $cut);
                $under = $engine->grade($test, $gender, 'Open', $cut - 1);

                $this->assertSame($above['label'], $on->grade, "{$name}: {$above['lo']} is {$above['label']}");
                $this->assertSame($above['score'], $on->score, "{$name}: {$above['lo']} scores {$above['score']}");
                $this->assertSame($below['label'], $under->grade, "{$name}: just under {$above['lo']} is {$below['label']}");
                $this->assertSame($below['score'], $under->score, "{$name}: just under {$above['lo']} scores {$below['score']}");
                $this->assertSame($set->id, $on->benchmark['benchmark_set_id'], $name);
                $this->assertFalse($on->cohortFallback, $name);

                $checked++;
            }

            // The open ends reach as far as any result can go.
            $this->assertSame($bands[0]['label'], $engine->grade($test, $gender, 'Open', -1_000_000_000)->grade, "{$name}: −∞");
            $this->assertSame(end($bands)['label'], $engine->grade($test, $gender, 'Open', 1_000_000_000)->grade, "{$name}: +∞");
        }

        // 15 standard_7 tests × 6 cuts + 3 sprints × 2 cuts, for each gender.
        $this->assertSame((15 * 6 + 3 * 2) * 2, $checked);
    }
}
