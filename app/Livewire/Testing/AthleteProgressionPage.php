<?php

namespace App\Livewire\Testing;

use App\Models\Athlete;
use App\Models\Campaign;
use App\Testing\Progression;
use App\Testing\ProgressionViews;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One athlete's progression within a campaign (ported from the Hub's Campaigns\AthleteProgression):
 * their finalised sessions over time and, test by test, each session's result and change — a
 * faster sprint counts as improved. Charts are server-rendered SVG; the PDF report is linked.
 */
#[Layout('layouts.app')]
class AthleteProgressionPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    #[Locked]
    public int $athleteId;

    public function mount(int $campaign, int $athlete, Progression $progression): void
    {
        $model = Campaign::query()->findOrFail($campaign);
        $this->authorize('view', $model);
        $athleteModel = Athlete::withTrashed()->findOrFail($athlete);

        // Only athletes with a result in this campaign's finalised sessions.
        abort_if($progression->forAthlete($model, $athleteModel->id) === [], 404);

        $this->campaignId = $model->id;
        $this->athleteId = $athleteModel->id;
    }

    public function render(ProgressionViews $views): View
    {
        $campaign = Campaign::query()->with(['team', 'tests'])->findOrFail($this->campaignId);

        return view('livewire.testing.athlete-progression-page', $views->athlete($campaign, Athlete::withTrashed()->findOrFail($this->athleteId)));
    }
}
