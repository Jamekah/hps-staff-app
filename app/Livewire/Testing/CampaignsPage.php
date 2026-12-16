<?php

namespace App\Livewire\Testing;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Campaigns: every campaign, active ones first. Every tester sees every team's
 * campaigns (HPS has no officers).
 */
#[Layout('layouts.app')]
class CampaignsPage extends Component
{
    use AuthorizesRequests;

    public string $search = '';

    public bool $showClosed = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Campaign::class);
    }

    public function render(): View
    {
        $term = trim($this->search);

        $query = fn (CampaignStatus $status) => Campaign::query()
            ->where('status', $status)
            ->with('team')
            ->withCount(['tests', 'sessions'])
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhereHas('team', fn ($team) => $team->withTrashed()->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return view('livewire.testing.campaigns-page', [
            'active' => $query(CampaignStatus::Active)->get(),
            'closed' => $this->showClosed ? $query(CampaignStatus::Closed)->get() : collect(),
            'closedCount' => Campaign::query()->where('status', CampaignStatus::Closed)->count(),
        ]);
    }
}
