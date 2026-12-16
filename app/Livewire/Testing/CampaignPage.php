<?php

namespace App\Livewire\Testing;

use App\Actions\Campaigns\UpdateCampaign;
use App\Actions\Sessions\CreateSession;
use App\Actions\Sessions\ManageParticipants;
use App\Enums\CampaignStatus;
use App\Enums\MembershipStatus;
use App\Models\Campaign;
use App\Models\Membership;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One campaign: its battery, its sessions, and the way to start a new session. Ported from the
 * Hub's Campaigns\Show. HPS adds "Add every athlete on the team" to the new-session sheet, so a
 * session is ready for results in one step.
 */
#[Layout('layouts.app')]
class CampaignPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    public bool $showSessionSheet = false;

    public string $sessionTitle = '';

    public string $sessionDate = '';

    public bool $addEveryone = true;

    public function mount(int $campaign): void
    {
        $model = Campaign::query()->findOrFail($campaign);
        $this->authorize('view', $model);

        $this->campaignId = $model->id;
    }

    public function openSessionSheet(): void
    {
        $this->authorize('create', [TestingSession::class, $this->campaign()]);

        $this->resetValidation();
        $this->sessionTitle = '';
        $this->sessionDate = today()->format('Y-m-d');
        $this->addEveryone = true;
        $this->showSessionSheet = true;
    }

    public function createSession(CreateSession $create, ManageParticipants $participants): void
    {
        $this->resetValidation();
        $campaign = $this->campaign();

        try {
            $session = DB::transaction(function () use ($create, $participants, $campaign): TestingSession {
                $session = $create->handle($this->user(), $campaign, ['title' => $this->sessionTitle, 'session_date' => $this->sessionDate]);

                if ($this->addEveryone && ($ids = $this->teamAthleteIds($campaign)) !== []) {
                    $participants->add($this->user(), $session, $ids);
                }

                return $session;
            });
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field) => [match ($field) {
                    'title' => 'sessionTitle',
                    'session_date' => 'sessionDate',
                    default => 'session',
                } => $messages])
                ->all());
        }

        session()->flash('status', __('Session “:title” created. The battery is now locked.', ['title' => $session->title]));

        $this->redirectRoute('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id], navigate: true);
    }

    public function setStatus(string $status, UpdateCampaign $update): void
    {
        $campaign = $this->campaign();
        $target = CampaignStatus::tryFrom($status);

        if ($target === null) {
            return;
        }

        try {
            $update->setStatus($this->user(), $campaign, $target);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', $campaign->isActive()
            ? __('“:name” is active again.', ['name' => $campaign->name])
            : __('“:name” is closed. It is kept, read-only.', ['name' => $campaign->name]));
    }

    public function render(): View
    {
        $campaign = $this->campaign()->load(['team', 'creator', 'tests.gradingScale']);

        $sessions = $campaign->sessions()->ordered()->withCount('activeParticipants')->get();

        return view('livewire.testing.campaign-page', [
            'campaign' => $campaign,
            'sessions' => $sessions,
            // Progression reads finalised sessions only, so the link appears with the first one.
            'hasFinalised' => $sessions->contains(fn (TestingSession $session) => $session->isFinalised()),
            'teamSize' => count($this->teamAthleteIds($campaign)),
            'canUpdate' => $this->user()->can('update', $campaign),
            'canAddSession' => $campaign->isActive() && $campaign->tests->isNotEmpty() && $this->user()->can('create', [TestingSession::class, $campaign]),
        ]);
    }

    /**
     * @return list<int>
     */
    private function teamAthleteIds(Campaign $campaign): array
    {
        return Membership::query()
            ->where('team_id', $campaign->team_id)
            ->where('status', MembershipStatus::Active)
            ->whereHas('athlete')
            ->pluck('athlete_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function campaign(): Campaign
    {
        return Campaign::query()->findOrFail($this->campaignId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
