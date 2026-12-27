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
 *
 * Several testers may have the same test open: a save sends only the values changed since this
 * page loaded them, and a value another tester has since saved differently is kept, flagged, and
 * replaced only if this tester saves again (RecordResults::saveTestChanges).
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

    /** What the page was given, to save only what changed. */
    #[Locked]
    public array $loaded = [];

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

        $typed = $this->entries;
        ['saved' => $saved, 'conflicts' => $conflicts] = $record->saveTestChanges($this->user(), $this->session(), $this->test(), $typed, $this->loaded);

        // Shows what everyone has saved. Values in conflict stay as typed, now measured against
        // the other tester's value, so saving again is a deliberate replacement.
        $this->loadEntries();

        foreach ($conflicts as $participantId => $sides) {
            foreach ($sides as $side => $fields) {
                foreach (array_keys($fields) as $field) {
                    $this->entries[$participantId][$side][$field] = trim((string) $typed[$participantId][$side][$field]);
                }
            }
        }

        if ($saved > 0) {
            session()->flash('status', trans_choice(':count athlete’s results saved and graded.|:count athletes’ results saved and graded.', $saved));
        } elseif ($conflicts === []) {
            session()->flash('status', __('Nothing new to save for this test.'));
        }

        $this->dispatch('results-saved', testId: $this->testId, entries: $this->loaded, current: $this->entries);
        $this->flagConflicts($conflicts);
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

        $this->loaded = $this->entries;
    }

    /**
     * Names every value that was not saved, and shows the other tester's value under each field.
     * The errors raise the "Please check the form" pop-up, as any failed press does.
     *
     * @param  array<int, array<string, array<int|string, string>>>  $conflicts  participant id → side → field → the stored value
     */
    private function flagConflicts(array $conflicts): void
    {
        if ($conflicts === []) {
            return;
        }

        $layout = TrialLayout::for($this->test());
        $names = $this->participants()->keyBy('id');
        $places = $cells = [];

        foreach ($conflicts as $participantId => $sides) {
            foreach ($sides as $side => $fields) {
                foreach ($fields as $field => $stored) {
                    $detail = trim(TrialLayout::sideLabel($side).' '.(count($layout->fields) > 1 ? $layout->labels[$field] : ''));
                    $places[] = ($names->get($participantId)?->athlete->full_name ?? '?').($detail === '' ? '' : ' ('.$detail.')');
                    $cells["entries.{$participantId}.{$side}.{$field}"] = $stored === '' ? __('Cleared by another tester') : __('Already saved: :value', ['value' => $stored]);
                }
            }
        }

        // First, so the pop-up opens with the explanation.
        $this->addError('results', __('Not saved, because another tester has since changed the same value: :places. Save again to replace theirs with yours, or enter their value to keep it.', ['places' => implode('; ', $places)]));

        foreach ($cells as $key => $message) {
            $this->addError($key, $message);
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
