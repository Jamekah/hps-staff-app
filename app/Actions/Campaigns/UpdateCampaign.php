<?php

namespace App\Actions\Campaigns;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Edit a campaign's details (name, description, context, start date), and close or reopen it.
 * The team never changes. Details stay editable after the battery locks.
 */
class UpdateCampaign
{
    public function __construct(private readonly ValidateCampaign $validate) {}

    /**
     * @param  array<string, mixed>  $details
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, Campaign $campaign, array $details): Campaign
    {
        Gate::forUser($user)->authorize('update', $campaign);

        $campaign->forceFill($this->validate->details($details))->save();

        return $campaign;
    }

    /**
     * Close (kept, read-only) or reopen a campaign. A campaign can only be active with at least
     * one test in its battery.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function setStatus(User $user, Campaign $campaign, CampaignStatus $status): Campaign
    {
        Gate::forUser($user)->authorize('update', $campaign);

        if ($status === CampaignStatus::Active && ! $campaign->tests()->exists()) {
            throw ValidationException::withMessages(['battery' => __('A campaign needs at least one test before it can be active.')]);
        }

        $campaign->forceFill(['status' => $status])->save();

        return $campaign;
    }
}
