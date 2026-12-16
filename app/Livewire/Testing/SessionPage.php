<?php

namespace App\Livewire\Testing;

use App\Actions\Sessions\ManageParticipants;
use App\Actions\Sessions\SetSessionStatus;
use App\Enums\MembershipStatus;
use App\Models\Athlete;
use App\Models\AthleteSessionResult;
use App\Models\SessionParticipant;
use App\Models\TestingSession;
use App\Models\TestResult;
use App\Models\User;
use App\Testing\ProgressionViews;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One testing session: who is taking part, how far each test has got, and finalise / reopen.
 * Ported from the Hub's Sessions\Show without age groups (HPS tests adults only). Once the
 * session is finalised it also shows the grade spread (each bar opens its athletes), a graph per
 * test with its grade bands, one gender at a time, and the PDF report.
 */
#[Layout('layouts.app')]
class SessionPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    #[Locked]
    public int $sessionId;

    public bool $showAddSheet = false;

    /** @var list<int|string> athlete ids ticked in the add sheet */
    public array $selected = [];

    public bool $showReopenSheet = false;

    public string $reopenReason = '';

    /** The grade whose athletes are listed in the sheet ("very-good", "ungraded"). */
    public ?string $gradeKey = null;

    /** The test whose graph is open (finalised sessions only). */
    public ?int $chartTestId = null;

    /** The gender shown in that graph; null = the larger group. */
    public ?string $chartGender = null;

    public function mount(int $campaign, int $session): void
    {
        $model = TestingSession::query()->where('campaign_id', $campaign)->findOrFail($session);
        $this->authorize('view', $model);

        $this->campaignId = $campaign;
        $this->sessionId = $model->id;
    }

    public function openAddSheet(): void
    {
        $this->authorize('update', $this->session());

        $this->resetValidation();
        $this->selected = [];
        $this->showAddSheet = true;
    }

    public function selectAll(): void
    {
        $this->selected = $this->addable()->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function addSelected(ManageParticipants $participants): void
    {
        $this->resetValidation();

        try {
            $added = $participants->add($this->user(), $this->session(), $this->selected);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['selected' => collect($exception->errors())->flatten()->all()]);
        }

        $this->selected = [];
        $this->showAddSheet = false;

        session()->flash('status', trans_choice(':count athlete added.|:count athletes added.', count($added)));
    }

    /** Bring an archived participant back (their earlier results are still there). */
    public function restore(int $participantId, ManageParticipants $participants): void
    {
        $participant = $this->participant($participantId);

        try {
            $participants->add($this->user(), $this->session(), [$participant->athlete_id]);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', __(':name is back in this session.', ['name' => $participant->athlete->full_name]));
    }

    public function archive(int $participantId, ManageParticipants $participants): void
    {
        try {
            $participant = $participants->archive($this->user(), $this->participant($participantId));
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', __(':name removed from this session. Anything recorded is kept.', ['name' => $participant->athlete->full_name]));
    }

    public function finalise(SetSessionStatus $status): void
    {
        try {
            $status->finalise($this->user(), $this->session());
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', __('Session finalised. Its results are now read-only.'));
    }

    public function openReopenSheet(): void
    {
        $this->authorize('reopen', $this->session());

        $this->reopenReason = '';
        $this->showReopenSheet = true;
    }

    public function reopen(SetSessionStatus $status): void
    {
        $this->validate(['reopenReason' => ['nullable', 'string', 'max:500']]);

        try {
            $status->reopen($this->user(), $this->session(), $this->reopenReason);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());
            $this->showReopenSheet = false;

            return;
        }

        $this->reopenReason = '';
        $this->showReopenSheet = false;

        session()->flash('status', __('Session reopened for corrections. Finalise it again when you are done.'));
    }

    public function openGrade(string $key): void
    {
        abort_unless($this->session()->isFinalised(), 403);

        $this->gradeKey = $key;
    }

    public function openTestChart(int $testId): void
    {
        $session = $this->session();
        abort_unless($session->isFinalised(), 403);
        abort_unless($session->campaign->tests()->whereKey($testId)->exists(), 404);

        $this->chartTestId = $testId;
        $this->chartGender = null;
    }

    public function showChartGender(string $gender): void
    {
        $this->chartGender = $gender;
    }

    public function closeChart(): void
    {
        $this->chartTestId = null;
        $this->chartGender = null;
    }

    public function render(ProgressionViews $views): View
    {
        $session = $this->session()->load(['campaign.team', 'campaign.tests', 'creator']);
        $rows = $session->participants()->with('athlete')->get()
            ->sortBy(fn (SessionParticipant $participant) => mb_strtolower($participant->athlete->full_name))
            ->values();
        $active = $rows->reject(fn (SessionParticipant $participant) => $participant->isArchived())->values();

        $results = AthleteSessionResult::query()
            ->where('testing_session_id', $session->id)
            ->withCount(['testResults as tests_recorded'])
            ->get()
            ->keyBy('session_participant_id');

        // test id → how many active participants have anything recorded for it.
        $progress = TestResult::query()
            ->whereIn('athlete_session_result_id', $results->filter(fn ($result) => $active->contains('id', $result->session_participant_id))->pluck('id'))
            ->selectRaw('test_definition_id, count(*) as done')
            ->groupBy('test_definition_id')
            ->pluck('done', 'test_definition_id');

        // Finalised sessions only: the grade spread, the athletes behind each bar, a test's graph.
        $analysis = $session->isFinalised() ? $views->session($session) : ['chartsAvailable' => false, 'distributionChart' => null, 'gradeGroups' => collect(), 'results' => collect()];
        $chartTest = $analysis['chartsAvailable'] && $this->chartTestId !== null ? $session->campaign->tests->firstWhere('id', $this->chartTestId) : null;

        return view('livewire.testing.session-page', [
            'session' => $session,
            'campaign' => $session->campaign,
            'active' => $active,
            'archived' => $rows->filter(fn (SessionParticipant $participant) => $participant->isArchived())->values(),
            'results' => $results,
            'progress' => $progress,
            'addable' => $this->showAddSheet ? $this->addable() : collect(),
            'editable' => ! $session->isFinalised() && $this->user()->can('update', $session),
            'canReopen' => $session->isFinalised() && $this->user()->can('reopen', $session),
            'chartsAvailable' => $analysis['chartsAvailable'],
            'distributionChart' => $analysis['distributionChart'],
            'gradeGroup' => $this->gradeKey === null ? null : $analysis['gradeGroups']->get($this->gradeKey),
            'testChart' => $chartTest === null ? null : $views->testChart($chartTest, $analysis['results'], $this->chartGender),
        ]);
    }

    /**
     * Active team members not already active in this session.
     *
     * @return Collection<int, Athlete>
     */
    private function addable(): Collection
    {
        $session = $this->session();

        return Athlete::query()
            ->whereHas('memberships', fn ($membership) => $membership->where('team_id', $session->campaign->team_id)->where('status', MembershipStatus::Active))
            ->whereNotIn('id', SessionParticipant::query()->where('testing_session_id', $session->id)->whereNull('archived_at')->select('athlete_id'))
            ->orderBy('full_name')
            ->get();
    }

    private function session(): TestingSession
    {
        return TestingSession::query()->where('campaign_id', $this->campaignId)->findOrFail($this->sessionId);
    }

    private function participant(int $participantId): SessionParticipant
    {
        return SessionParticipant::query()->where('testing_session_id', $this->sessionId)->findOrFail($participantId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
