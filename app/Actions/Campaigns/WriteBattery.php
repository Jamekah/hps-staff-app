<?php

namespace App\Actions\Campaigns;

use App\Models\Campaign;
use Illuminate\Support\Facades\DB;

/**
 * Writes a campaign's ordered battery rows. Callers validate the test ids and check the battery
 * is unlocked first.
 */
final class WriteBattery
{
    /**
     * @param  list<int>  $testIds
     */
    public static function insert(Campaign $campaign, array $testIds): void
    {
        $now = now();

        DB::table('campaign_tests')->insert(array_map(fn (int $testId, int $index) => [
            'campaign_id' => $campaign->id,
            'test_definition_id' => $testId,
            'position' => $index + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $testIds, array_keys($testIds)));

        $campaign->unsetRelation('tests');
    }

    public static function clear(Campaign $campaign): void
    {
        DB::table('campaign_tests')->where('campaign_id', $campaign->id)->delete();

        $campaign->unsetRelation('tests');
    }
}
