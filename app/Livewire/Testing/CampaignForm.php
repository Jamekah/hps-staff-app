<?php

namespace App\Livewire\Testing;

use App\Actions\Campaigns\CreateCampaign;
use App\Actions\Campaigns\UpdateCampaign;
use App\Actions\Campaigns\UpdateCampaignBattery;
use App\Enums\CampaignContext;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create or edit a campaign: its details and its battery (the ordered tests every session
 * uses). The battery can change until the first session locks it; the details always can.
 * Ported from the Hub's Campaigns\Form.
 */
#[Layout('layouts.app')]
class CampaignForm extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public ?int $campaignId = null;

    public string $teamId = '';

    public string $name = '';

    public string $description = '';

    public string $context = '';

    public string $startDate = '';

    /** @var list<int> the battery, in order */
    public array $battery = [];

    public string $category = '';

    public function mount(?int $campaign = null): void
    {
        if ($campaign === null) {
            $this->authorize('create', Campaign::class);

            $requested = request()->integer('team');
            $teams = $this->teams();
            $this->teamId = match (true) {
                $requested > 0 && $teams->contains('id', $requested) => (string) $requested,
                $teams->count() === 1 => (string) $teams->first()->id,
                default => '',
            };
            $this->startDate = today()->format('Y-m-d');

            return;
        }

        $model = Campaign::query()->findOrFail($campaign);
        $this->authorize('update', $model);

        $this->campaignId = $model->id;
        $this->teamId = (string) $model->team_id;
        $this->name = $model->name;
        $this->description = (string) $model->description;
        $this->context = (string) $model->context?->value;
        $this->startDate = (string) $model->start_date?->format('Y-m-d');
        $this->battery = array_values($model->tests()->pluck('test_definitions.id')->map(fn ($id) => (int) $id)->all());
    }

    public function addTest(int $testId): void
    {
        if (! $this->batteryEditable() || in_array($testId, $this->battery, true) || count($this->battery) >= Campaign::MAX_TESTS) {
            return;
        }

        if (TestDefinition::query()->availableForBatteries()->whereKey($testId)->exists()) {
            $this->battery[] = $testId;
            $this->resetErrorBag('battery');
        }
    }

    public function removeTest(int $testId): void
    {
        if ($this->batteryEditable()) {
            $this->battery = array_values(array_filter($this->battery, fn (int $id) => $id !== $testId));
        }
    }

    public function moveTest(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        if (! $this->batteryEditable() || ! isset($this->battery[$index], $this->battery[$target])) {
            return;
        }

        $battery = $this->battery;
        [$battery[$index], $battery[$target]] = [$battery[$target], $battery[$index]];
        $this->battery = array_values($battery);
    }

    public function save(CreateCampaign $create, UpdateCampaign $update, UpdateCampaignBattery $updateBattery): void
    {
        $this->resetValidation();

        $details = ['name' => $this->name, 'description' => $this->description, 'context' => $this->context, 'start_date' => $this->startDate];

        try {
            if ($this->campaignId === null) {
                $team = Team::query()->find((int) $this->teamId)
                    ?? throw ValidationException::withMessages(['team_id' => __('Choose a team.')]);

                $campaign = $create->handle($this->user(), $team, $details, $this->battery);
            } else {
                $campaign = Campaign::query()->findOrFail($this->campaignId);

                DB::transaction(function () use ($update, $updateBattery, $campaign, $details): void {
                    $update->handle($this->user(), $campaign, $details);

                    if ($campaign->batteryEditable()) {
                        $updateBattery->handle($this->user(), $campaign, $this->battery);
                    }
                });
            }
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field) => [match ($field) {
                    'team_id' => 'teamId',
                    'start_date' => 'startDate',
                    default => $field,
                } => $messages])
                ->all());
        }

        session()->flash('status', $this->campaignId === null
            ? __('“:name” created. Add a session when you are ready to test.', ['name' => $campaign->name])
            : __('“:name” saved.', ['name' => $campaign->name]));

        $this->redirectRoute('testing.campaigns.show', ['campaign' => $campaign->id], navigate: true);
    }

    public function render(): View
    {
        $campaign = $this->campaignId === null ? null : Campaign::query()->with('team')->find($this->campaignId);
        $catalogue = TestDefinition::query()->availableForBatteries()->with('gradingScale')->get();
        // A test already in the battery but since disabled stays visible in the battery list.
        $batteryTests = TestDefinition::query()->with('gradingScale')->whereIn('id', $this->battery)->get()->keyBy('id');

        return view('livewire.testing.campaign-form', [
            'campaign' => $campaign,
            'teams' => $this->campaignId === null ? $this->teams() : collect(),
            'contexts' => CampaignContext::cases(),
            'editable' => $this->batteryEditable(),
            'categories' => $catalogue->pluck('category')->filter()->unique()->sort()->values(),
            'catalogue' => $catalogue
                ->when($this->category !== '', fn (Collection $tests) => $tests->where('category', $this->category))
                ->sortBy([fn (TestDefinition $a, TestDefinition $b) => [(string) $a->category, $a->name] <=> [(string) $b->category, $b->name]])
                ->values(),
            'batteryTests' => collect($this->battery)->map(fn (int $id) => $batteryTests->get($id))->filter()->values(),
            'maxTests' => Campaign::MAX_TESTS,
        ]);
    }

    private function batteryEditable(): bool
    {
        if ($this->campaignId === null) {
            return true;
        }

        return (bool) Campaign::query()->find($this->campaignId)?->batteryEditable();
    }

    /**
     * Active teams a campaign can be created for.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Team>
     */
    private function teams(): \Illuminate\Database\Eloquent\Collection
    {
        return Team::query()->orderBy('name')->get(['id', 'name', 'sport']);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
