<?php

namespace App\Livewire\Testing;

use App\Actions\Results\GradeParticipant;
use App\Actions\Results\RecordResults;
use App\Actions\Sessions\ArrangeSheets;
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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Result entry by paper sheet. On the day, results are written on paper: a few athletes across
 * the top of each sheet, in the order they lined up, and every test down the side. This page
 * lets the tester rebuild each sheet (athletes in column order) and type it in laid out like
 * the paper, one sheet at a time. "By test" (SessionResultsPage) stays for entering a station
 * live.
 *
 * Unsaved entries are kept in the browser, as on the by-test page (testing-drafts.js, under
 * …:sheet:{n}). A save sends only the athlete × test pairs that changed since the page loaded,
 * so it never overwrites a result someone else saved for another test meanwhile.
 */
#[Layout('layouts.app')]
class SessionSheetsPage extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $campaignId;

    #[Locked]
    public int $sessionId;

    #[Url(as: 'sheet')]
    public ?int $sheetNo = null;

    /** @var array<int, array<int, array<string, array<int|string, string>>>> participant id → test id → side → field → value */
    public array $sheetEntries = [];

    /** What the page loaded, to send only what changed. */
    #[Locked]
    public array $sheetLoaded = [];

    // ---- Building a sheet ------------------------------------------------------------------

    public bool $arranging = false;

    /** The sheet being rebuilt, or null for a new one. */
    #[Locked]
    public ?int $arrangeSheet = null;

    /** @var list<int> participant ids in paper order */
    public array $picked = [];

    public function mount(int $campaign, int $session): void
    {
        $model = TestingSession::query()->where('campaign_id', $campaign)->findOrFail($session);
        $this->authorize('view', $model);

        $this->campaignId = $campaign;
        $this->sessionId = $model->id;
        $this->selectSheet($this->sheetNo);
    }

    public function selectSheet(?int $sheet): void
    {
        $this->resetValidation();
        $count = $this->sheetCount();
        $this->sheetNo = $count === 0 ? null : max(1, min($count, $sheet ?? 1));
        $this->loadSheet();
    }

    public function startNewSheet(): void
    {
        $this->authorize('update', $this->session());
        $this->resetValidation();
        $this->arrangeSheet = null;
        $this->picked = [];
        $this->arranging = true;
    }

    public function startEditSheet(): void
    {
        $this->authorize('update', $this->session());
        $this->resetValidation();
        $this->arrangeSheet = $this->sheetNo;
        $this->picked = $this->sheetParticipants()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->arranging = true;
    }

    public function pick(int $participantId): void
    {
        if (! in_array($participantId, $this->picked, true) && count($this->picked) < ArrangeSheets::MAX_PER_SHEET) {
            $this->picked[] = $participantId;
        }
    }

    public function unpick(int $index): void
    {
        $picked = $this->picked;
        unset($picked[$index]);
        $this->picked = array_values($picked);
    }

    /** One column left (-1) or right (+1). */
    public function movePicked(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        if (isset($this->picked[$index], $this->picked[$target])) {
            $picked = $this->picked;
            [$picked[$index], $picked[$target]] = [$picked[$target], $picked[$index]];
            $this->picked = $picked;
        }
    }

    public function closeArrange(): void
    {
        $this->arranging = false;
        $this->picked = [];
        $this->resetValidation();
    }

    public function saveArrangement(ArrangeSheets $sheets): void
    {
        $number = $sheets->save($this->user(), $this->session(), $this->arrangeSheet, $this->picked);

        $this->arranging = false;
        $this->picked = [];
        $this->selectSheet($number);
        session()->flash('status', __('Sheet :n saved. Enter its results below, then Save.', ['n' => $number]));
    }

    public function removeSheet(ArrangeSheets $sheets): void
    {
        if ($this->sheetNo === null) {
            return;
        }

        $removed = $this->sheetNo;
        $sheets->remove($this->user(), $this->session(), $removed);

        $this->selectSheet($removed);
        session()->flash('status', __('Sheet :n removed. Its athletes and their results stay in the session.', ['n' => $removed]));
    }

    public function save(RecordResults $record): void
    {
        $this->resetValidation();

        $changed = [];

        foreach ($this->sheetLoaded as $participantId => $tests) {
            foreach ($tests as $testId => $loaded) {
                $current = $this->sheetEntries[$participantId][$testId] ?? $loaded;

                if ($this->asText($current) !== $this->asText($loaded)) {
                    $changed[$participantId][$testId] = $current;
                }
            }
        }

        if ($changed === []) {
            session()->flash('status', __('Nothing new to save on this sheet.'));

            return;
        }

        try {
            $saved = $record->saveSheet($this->user(), $this->session(), $changed, 'sheetEntries');
        } catch (ValidationException $exception) {
            throw $this->withLocations($exception);
        }

        $this->loadSheet();
        session()->flash('status', trans_choice(':count athlete’s results saved and graded.|:count athletes’ results saved and graded.', $saved));
        $this->dispatch('results-saved', sheet: $this->sheetNo, entries: $this->sheetEntries);
    }

    public function render(): View
    {
        $session = $this->session()->load(['campaign.team', 'campaign.tests.gradingScale']);
        $battery = $session->campaign->tests->values();
        $current = $this->sheetParticipants();
        $everyone = $this->participants();

        return view('livewire.testing.session-sheets-page', [
            'session' => $session,
            'campaign' => $session->campaign,
            'battery' => $battery,
            'layouts' => $battery->mapWithKeys(fn (TestDefinition $test) => [$test->id => TrialLayout::for($test)]),
            'athletes' => $current,
            'everyone' => $everyone,
            // sheet number → athletes on it (a sheet whose athletes were all removed shows 0)
            'sheets' => collect(range(1, max(1, $this->sheetCount())))
                ->take($this->sheetCount())
                ->mapWithKeys(fn (int $number) => [$number => $everyone->where('sheet', $number)->count()]),
            'unsheeted' => $everyone->whereNull('sheet')->count(),
            // "participant id:test id" → the stored, graded TestResult
            'graded' => $current->isEmpty() ? collect() : TestResult::query()
                ->whereIn('athlete_session_result_id', AthleteSessionResult::query()
                    ->where('testing_session_id', $session->id)
                    ->whereIn('session_participant_id', $current->pluck('id'))
                    ->select('id'))
                ->with(['athleteSessionResult:id,session_participant_id'])
                ->get()
                ->keyBy(fn (TestResult $result) => $result->athleteSessionResult->session_participant_id.':'.$result->test_definition_id),
            'editable' => ! $session->isFinalised() && $this->user()->can('update', $session),
            'maxPerSheet' => ArrangeSheets::MAX_PER_SHEET,
            'draftKey' => 'hps.testing.draft:'.$this->user()->id.':'.$session->id.':sheet:'.($this->sheetNo ?? 0),
        ]);
    }

    private function loadSheet(): void
    {
        $session = $this->session()->load('campaign.tests');
        $grader = app(GradeParticipant::class);

        $this->sheetEntries = [];

        foreach ($this->sheetParticipants() as $participant) {
            $stored = $grader->storedRaw($participant);

            foreach ($session->campaign->tests as $test) {
                $fields = TrialLayout::for($test)->blank();

                foreach ($fields as $side => $values) {
                    foreach (array_keys($values) as $field) {
                        $fields[$side][$field] = (string) ($stored[$test->id][$side][$field] ?? '');
                    }
                }

                $this->sheetEntries[$participant->id][$test->id] = $fields;
            }
        }

        $this->sheetLoaded = $this->sheetEntries;
    }

    /**
     * The cell messages alone ("At most 3 decimal places…") do not say whose cell, and the same
     * message on several cells reads once in the pop-up. A first line names every cell to fix.
     */
    private function withLocations(ValidationException $exception): ValidationException
    {
        $errors = $exception->errors();
        $participants = $this->sheetParticipants()->keyBy('id');
        $tests = $this->session()->campaign->tests->keyBy('id');
        $places = [];

        foreach (array_keys($errors) as $key) {
            if (preg_match('/^sheetEntries\.(\d+)\.(\d+)\.(\w+)\.(\w+)$/', $key, $match) !== 1) {
                continue;
            }

            $test = $tests->get((int) $match[2]);

            if ($test === null) {
                continue;
            }

            $layout = TrialLayout::for($test);
            $field = $layout->isComposite() ? $match[4] : (int) $match[4];
            $detail = trim(($match[3] === 'N' ? '' : TrialLayout::sideLabel($match[3]).' ').(count($layout->fields) > 1 ? ($layout->labels[$field] ?? '') : ''));
            $places[] = ($participants->get((int) $match[1])?->athlete->full_name ?? '?').' ('.$test->name.($detail === '' ? '' : ', '.$detail).')';
        }

        if ($places === []) {
            return $exception;
        }

        return ValidationException::withMessages([
            'results' => trans_choice('Fix 1 value on this sheet: :places.|Fix :count values on this sheet: :places.', count($places), ['places' => implode('; ', $places)]),
            ...$errors,
        ]);
    }

    /** Values as trimmed strings, so "35" and 35 and " 35" compare equal. */
    private function asText(mixed $value): mixed
    {
        return is_array($value)
            ? array_map(fn ($item) => $this->asText($item), $value)
            : trim((string) $value);
    }

    private function sheetCount(): int
    {
        // Counted over everyone, removed athletes included, as ArrangeSheets numbers them.
        return (int) SessionParticipant::query()->where('testing_session_id', $this->sessionId)->max('sheet');
    }

    /**
     * The current sheet's athletes, in column order.
     *
     * @return Collection<int, SessionParticipant>
     */
    private function sheetParticipants(): Collection
    {
        if ($this->sheetNo === null) {
            return collect();
        }

        return SessionParticipant::query()
            ->where('testing_session_id', $this->sessionId)
            ->whereNull('archived_at')
            ->where('sheet', $this->sheetNo)
            ->orderBy('sheet_position')
            ->with('athlete')
            ->get();
    }

    /**
     * Everyone in the session, by name.
     *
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
