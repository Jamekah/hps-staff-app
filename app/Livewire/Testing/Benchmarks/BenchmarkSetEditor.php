<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Enums\TestDirection;
use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\GradingScaleBand;
use App\Models\TestDefinition;
use App\Testing\Catalogue\BenchmarkCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The benchmark for one test × gender (the owner only). Shows the active version and every
 * earlier one, and publishes a new version from the form (copy-on-write: the old version is
 * superseded and kept). "Copy this version" fills the form from an earlier version, so restoring
 * one is publishing its bands again. Nothing is published unless BenchmarkSetValidator passes it.
 * Ported from the Hub's SuperAdmin\BenchmarkSetEditor, without retiring.
 */
#[Layout('layouts.app')]
class BenchmarkSetEditor extends Component
{
    use RequiresBenchmarkOwner;

    #[Locked]
    public int $testId;

    #[Locked]
    public int $cohortId;

    /**
     * One row per scale band, up the measurement axis: label, score, lo ("From"), hi ("To").
     *
     * @var list<array{label: string, score: int|null, lo: string, hi: string}>
     */
    public array $rows = [];

    public string $note = '';

    /** The version the form was last filled from (null: the scale's empty layout). */
    public ?int $filledFrom = null;

    public function mount(int $test, int $cohort): void
    {
        $this->testId = TestDefinition::query()->findOrFail($test)->id;
        $this->cohortId = Cohort::query()->findOrFail($cohort)->id;

        $this->fillFrom($this->activeSet());
    }

    /**
     * Start the form from an earlier version's bands (to restore or adjust it).
     */
    public function copyVersion(int $setId): void
    {
        $set = BenchmarkSet::query()
            ->where('test_id', $this->testId)
            ->where('cohort_id', $this->cohortId)
            ->findOrFail($setId);

        $this->resetValidation();
        $this->fillFrom($set);
        $this->note = "Restored from version {$set->version}.";

        session()->flash('status', "The form now holds version {$set->version}. Publish to make it the new version.");
    }

    public function save(BenchmarkCatalogue $catalogue): void
    {
        $this->resetValidation();
        $previous = $this->activeSet();

        try {
            $set = $catalogue->publish([
                'test_id' => $this->testId,
                'cohort_id' => $this->cohortId,
                'bands' => $this->rows,
                'note' => $this->note,
            ]);
        } catch (ValidationException $exception) {
            // Errors on one band's field ("bands.2.lo") show under that row's input.
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field) => [preg_replace('/^bands\.(\d+)\./', 'rows.$1.', $field) ?? $field => $messages])
                ->all());
        }

        if ($previous !== null && $set->id === $previous->id) {
            session()->flash('status', "No change: these bands are already version {$set->version}.");

            return;
        }

        $this->note = '';
        $this->fillFrom($set);

        session()->flash('status', "Version {$set->version} published. New campaigns grade with it; campaigns already started keep their versions.");
    }

    public function render(): View
    {
        $test = TestDefinition::query()->with('gradingScale.bands')->findOrFail($this->testId);
        $history = BenchmarkSet::query()
            ->where('test_id', $this->testId)
            ->where('cohort_id', $this->cohortId)
            ->with(['bands', 'creator', 'scale'])
            ->orderByDesc('version')
            ->get();

        return view('livewire.testing.benchmarks.benchmark-set-editor', [
            'test' => $test,
            'cohort' => Cohort::query()->findOrFail($this->cohortId),
            'active' => $history->first(fn (BenchmarkSet $set) => $set->isActive()),
            'history' => $history,
            'nextVersion' => ((int) $history->max('version')) + 1,
        ]);
    }

    private function activeSet(): ?BenchmarkSet
    {
        return BenchmarkSet::query()
            ->active()
            ->where('test_id', $this->testId)
            ->where('cohort_id', $this->cohortId)
            ->with('bands')
            ->first();
    }

    /**
     * Rows from a stored version, or — with none — the test's scale bands laid out up the
     * measurement axis (worst first for higher-is-better, best first for lower-is-better).
     */
    private function fillFrom(?BenchmarkSet $set): void
    {
        $this->filledFrom = $set?->version;

        if ($set !== null) {
            $this->rows = array_map(fn (array $band) => [
                'label' => $band['label'],
                'score' => $band['score'],
                'lo' => (string) $band['lo'],
                'hi' => (string) $band['hi'],
            ], $set->bandsArray());

            return;
        }

        $test = TestDefinition::query()->with('gradingScale.bands')->findOrFail($this->testId);
        $bands = $test->gradingScale->bands->values();

        if ($test->direction === TestDirection::LowerIsBetter) {
            $bands = $bands->reverse()->values();
        }

        $this->rows = array_values($bands
            ->map(fn (GradingScaleBand $band) => ['label' => $band->label, 'score' => $band->score, 'lo' => '', 'hi' => ''])
            ->all());
    }
}
