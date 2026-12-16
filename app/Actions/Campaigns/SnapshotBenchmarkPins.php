<?php

namespace App\Actions\Campaigns;

use App\Grading\ResolvesBenchmarks;
use App\Models\Campaign;
use App\Models\CampaignBenchmarkPin;
use App\Models\Cohort;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Pins, for every battery test × every cohort, the benchmark set the E3 resolver returns as
 * ACTIVE right now (exact cohort → same-gender Open → none). Replaces the campaign's previous
 * pins — allowed only while its battery is unlocked. E7 grades with these pins.
 */
class SnapshotBenchmarkPins
{
    public function __construct(private readonly ResolvesBenchmarks $benchmarks) {}

    public function handle(Campaign $campaign): void
    {
        if ($campaign->battery_locked) {
            throw new LogicException('A locked campaign’s benchmark pins never change.');
        }

        DB::transaction(function () use ($campaign): void {
            CampaignBenchmarkPin::query()->where('campaign_id', $campaign->id)->delete();

            $cohorts = Cohort::query()->ordered()->get();
            $now = now();

            foreach ($campaign->tests()->get() as $test) {
                foreach ($cohorts as $cohort) {
                    $resolution = $this->benchmarks->resolveBenchmarkSet($test, $cohort->gender, $cohort->age_group);

                    $pin = new CampaignBenchmarkPin;
                    $pin->forceFill([
                        'campaign_id' => $campaign->id,
                        'test_definition_id' => $test->id,
                        'cohort_id' => $cohort->id,
                        'benchmark_set_id' => $resolution->set?->id,
                        'cohort_fallback' => $resolution->usedFallback,
                        'flag' => $resolution->set === null ? CampaignBenchmarkPin::FLAG_NO_BENCHMARK : null,
                        'created_at' => $now,
                    ])->save();
                }
            }
        });
    }
}
