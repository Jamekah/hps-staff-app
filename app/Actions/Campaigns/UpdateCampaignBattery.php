<?php

namespace App\Actions\Campaigns;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Replace a campaign's battery (add, remove, reorder) — only while it is UNLOCKED and the
 * campaign is active. Any change re-pins the benchmark sets for the new battery. An unchanged
 * battery writes nothing.
 */
class UpdateCampaignBattery
{
    public function __construct(
        private readonly ValidateCampaign $validate,
        private readonly SnapshotBenchmarkPins $snapshot,
    ) {}

    /**
     * @param  array<array-key, mixed>  $testIds  the whole new battery, in order
     *
     * @throws AuthorizationException
     * @throws ValidationException when the battery is locked or invalid
     */
    public function handle(User $user, Campaign $campaign, array $testIds): Campaign
    {
        Gate::forUser($user)->authorize('update', $campaign);

        return DB::transaction(function () use ($campaign, $testIds): Campaign {
            // Lock the row: E6b's first session flips battery_locked under the same lock.
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($campaign->battery_locked) {
                throw ValidationException::withMessages(['battery' => __('The battery is locked because testing has begun. It can no longer change.')]);
            }

            if (! $campaign->isActive()) {
                throw ValidationException::withMessages(['battery' => __('This campaign is closed. Reopen it to change the battery.')]);
            }

            $current = array_values($campaign->tests()->pluck('test_definitions.id')->map(fn ($id) => (int) $id)->all());
            $battery = $this->validate->battery($testIds, $current);

            if ($battery === $current) {
                return $campaign;
            }

            WriteBattery::clear($campaign);
            WriteBattery::insert($campaign, $battery);
            $this->snapshot->handle($campaign);

            $campaign->touch();

            return $campaign;
        });
    }
}
