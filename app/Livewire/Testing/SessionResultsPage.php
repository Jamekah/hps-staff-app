<?php

namespace App\Livewire\Testing;

use App\Actions\Results\GradeParticipant;
use App\Actions\Results\RecordResults;
use App\Grading\TrialLayout;
use App\Models\AthleteSessionResult;
use App\Models\SessionParticipant;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\TestResult;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Result entry, one test (station) at a time for everyone in the session. Ported from the Hub's
 * Sessions\Results. Every save grades straight away against the campaign's pinned benchmarks.
 *
 * HPS addition: entries not yet saved are kept in the browser (localStorage, per user, session
 * and test) by the page's script, so a dropped connection or a reload loses nothing. The server
 * tells the page when a save succeeded ("results-saved") so it can clear that draft.
 */
#[Layout('layouts.app')]
class SessionResultsPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    #[Locked]
    public int $sessionId;

    #[Url(as: 'test')]
    public ?int $testId = null;

    /** @var array<int, array<string, array<int|string, string>>> participant id → side → field → value */
    public array $entries = [];

    public function mount(int $campaign, int $session): void
    {
        $model = TestingSession::query()->where('campaign_id', $campaign)->findOrFail($session);
        $this->authorize('view', $model);

        $this->campaignId = $campaign;
        $this->sessionId = $model->id;
        $this->selectTest($this->testId);
    }

    public function updatedTestId(mixed $value): void
    {
        $this->resetValidation();
        $this->selectTest(is_numeric($value) ? (int) $value : null);
    }

    public function selectStation(int $testId): void
    {
        $this->resetValidation();
        $this->selectTest($testId);
    }

    public function save(RecordResults $record): void
    {
        $this->resetValidation();

        $record->saveTest($this->user(), $this->session(), $this->test(), $this->entries);

        $this->loadEntries();

        // Blank rows are saved too (blank means not done), so count the athletes with a value.
        $withData = collect($this->entries)
            ->filter(fn (array $sides) => collect($sides)->flatten()->contains(fn ($value) => trim((string) $value) !== ''))
            ->count();

        session()->flash('status', $withData === 0
            ? __('Saved. Nobody has a result for this test yet.')
            : trans_choice(':count athlete’s results saved and graded.|:count athletes’ results saved and graded.', $withData));
        $this->dispatch('results-saved', testId: $this->testId, entries: $this->entries);
    }

    public function render(): View
    {
        $session = $this->session()->load(['campaign.team', 'campaign.tests.gradingScale']);
        $test = $this->test();
        $battery = $session->campaign->tests->values();
        $position = $battery->search(fn (TestDefinition $option) => $option->id === $test->id);

        return view('livewire.testing.session-results-page', [
            'session' => $session,
            'campaign' => $session->campaign,
            'battery' => $battery,
            'test' => $test,
            'previous' => $position > 0 ? $battery[$position - 1] : null,
            'next' => $battery[$position + 1] ?? null,
            'layout' => TrialLayout::for($test),
            'participants' => $this->participants(),
            // participant id → the stored, graded TestResult for this test
            'graded' => TestResult::query()
                ->where('test_definition_id', $test->id)
                ->whereIn('athlete_session_result_id', AthleteSessionResult::query()->where('testing_session_id', $session->id)->select('id'))
                ->with(['athleteSessionResult:id,session_participant_id'])
                ->get()
                ->keyBy(fn (TestResult $result) => $result->athleteSessionResult->session_participant_id),
            'editable' => ! $session->isFinalised() && $this->user()->can('update', $session),
            'draftKey' => 'hps.testing.draft:'.$this->user()->id.':'.$session->id.':'.$test->id,
        ]);
    }

    private function selectTest(?int $testId): void
    {
        $battery = $this->session()->campaign->tests()->pluck('test_definitions.id')->map(fn ($id) => (int) $id);

        $this->testId = $testId !== null && $battery->contains($testId) ? $testId : $battery->first();
        $this->loadEntries();
    }

    private function loadEntries(): void
    {
        $test = $this->test();
        $layout = TrialLayout::for($test);
        $grader = app(GradeParticipant::class);

        $this->entries = [];

        foreach ($this->participants() as $participant) {
            $stored = $grader->storedRaw($participant)[$test->id] ?? [];
            $fields = $layout->blank();

            foreach ($fields as $side => $values) {
                foreach (array_keys($values) as $field) {
                    $fields[$side][$field] = (string) ($stored[$side][$field] ?? '');
                }
            }

            $this->entries[$participant->id] = $fields;
        }
    }

    /**
     * @return Collection<int, SessionParticipant>
     */
    private function participants(): Collection
    {
        return SessionParticipant::query()
            ->where('testing_session_id', $this->sessionId)
            ->whereNull('archived_at')
            ->with('athlete')
            ->get()
            ->sortBy(fn (SessionParticipant $participant) => mb_strtolower($participant->athlete->full_name))
            ->values();
    }

    private function test(): TestDefinition
    {
        return $this->session()->campaign->tests()->with('gradingScale')->whereKey((int) $this->testId)->firstOrFail();
    }

    private function session(): TestingSession
    {
        return TestingSession::query()->where('campaign_id', $this->campaignId)->findOrFail($this->sessionId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
