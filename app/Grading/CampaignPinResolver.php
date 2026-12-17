<?php

namespace App\Grading;

use App\Enums\Gender;
use App\Models\Campaign;
use App\Models\CampaignBenchmarkPin;
use App\Models\Cohort;
use App\Models\TestDefinition;
use Illuminate\Support\Collection;

/**
 * Benchmark lookup backed by a campaign's PINS (Phase 2, E7) — what results are graded with.
 * Unlike the E3 resolver it never looks at the currently-active versions: each (test, cohort)
 * gets the benchmark set pinned when the campaign's battery was set, even if superseded since.
 *
 *  - the pin for the athlete's exact cohort (its own set, or the Open set it fell back to, or
 *    none — a pinned "no benchmark" stays none);
 *  - a cohort created after the campaign has no pin → the pin of the same gender's Open cohort;
 *  - otherwise none. Never crosses gender.
 */
final class CampaignPinResolver implements ResolvesBenchmarks
{
    /** @var Collection<int, CampaignBenchmarkPin> */
    private Collection $pins;

    public function __construct(Campaign $campaign)
    {
        $this->pins = $campaign->pins()->with(['cohort', 'benchmarkSet.bands'])->get();
    }

    public function resolveBenchmarkSet(TestDefinition|int $test, Gender|string $gender, string $ageGroup): BenchmarkResolution
    {
        $testId = $test instanceof TestDefinition ? $test->id : $test;
        $gender = $gender instanceof Gender ? $gender->value : $gender;

        $pin = $this->pinFor($testId, $gender, $ageGroup);

        if ($pin !== null) {
            return new BenchmarkResolution($pin->benchmarkSet, $pin->cohort_fallback, $gender, $ageGroup);
        }

        if (strcasecmp(trim($ageGroup), Cohort::OPEN) !== 0 && ($open = $this->pinFor($testId, $gender, Cohort::OPEN)) !== null) {
            return new BenchmarkResolution($open->benchmarkSet, true, $gender, $ageGroup);
        }

        return new BenchmarkResolution(null, false, $gender, $ageGroup);
    }

    private function pinFor(int $testId, string $gender, string $ageGroup): ?CampaignBenchmarkPin
    {
        return $this->pins->first(fn (CampaignBenchmarkPin $pin) => $pin->test_definition_id === $testId
            && strcasecmp($pin->cohort->gender, trim($gender)) === 0
            && strcasecmp($pin->cohort->age_group, trim($ageGroup)) === 0);
    }
}
