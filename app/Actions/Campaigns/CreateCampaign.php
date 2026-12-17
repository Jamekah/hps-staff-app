<?php

namespace App\Actions\Campaigns;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Create a campaign for a team with its battery (at least one enabled catalogue test), and pin
 * the benchmark set active for every battery test × cohort at this moment.
 */
class CreateCampaign
{
    public function __construct(
        private readonly ValidateCampaign $validate,
        private readonly SnapshotBenchmarkPins $snapshot,
    ) {}

    /**
     * @param  array<string, mixed>  $details  name, description, context, start_date
     * @param  array<array-key, mixed>  $testIds  the battery, in order
     *
     * @throws AuthorizationException unless the user may manage this team's campaigns
     * @throws ValidationException
     */
    public function handle(User $user, Team $team, array $details, array $testIds): Campaign
    {
        Gate::forUser($user)->authorize('create', [Campaign::class, $team]);

        if ($team->trashed()) {
            throw ValidationException::withMessages(['team_id' => __('Campaigns can only be created for active teams.')]);
        }

        $data = $this->validate->details($details);
        $battery = $this->validate->battery($testIds);

        return DB::transaction(function () use ($user, $team, $data, $battery): Campaign {
            $campaign = new Campaign;
            $campaign->forceFill([
                ...$data,
                'team_id' => $team->id,
                'status' => CampaignStatus::Active,
                'battery_locked' => false,
                'created_by' => $user->id,
            ])->save();

            WriteBattery::insert($campaign, $battery);
            $this->snapshot->handle($campaign);

            return $campaign;
        });
    }
}
