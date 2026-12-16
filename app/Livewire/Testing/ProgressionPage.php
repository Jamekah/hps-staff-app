<?php

namespace App\Livewire\Testing;

use App\Models\Campaign;
use App\Testing\ProgressionViews;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A campaign's progression (ported from the Hub's Campaigns\Progression): athletes × finalised
 * sessions, each cell the athlete's Total % with its change against their previous result in this
 * campaign (or "Baseline"), and the latest finalised session's grade distribution. Read-only.
 */
#[Layout('layouts.app')]
class ProgressionPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    public function mount(int $campaign): void
    {
        $model = Campaign::query()->findOrFail($campaign);
        $this->authorize('view', $model);
        $this->campaignId = $model->id;
    }

    public function render(ProgressionViews $views): View
    {
        return view('livewire.testing.progression-page', $views->campaign(Campaign::query()->with('team')->findOrFail($this->campaignId)));
    }
}
