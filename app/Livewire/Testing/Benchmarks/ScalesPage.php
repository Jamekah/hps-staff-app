<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\GradeVocabularyTier;
use App\Models\GradingScale;
use App\Testing\Catalogue\GradingCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Benchmarks → Scales (the owner only): the grading scales, and the grade names and
 * colours they draw on. The grade vocabulary is shown read-only: in HPS a grade colour may only
 * ever mean its grade, so it is not editable here. Ported from the Hub's SuperAdmin\GradingScales.
 */
#[Layout('layouts.app')]
class ScalesPage extends Component
{
    use RequiresBenchmarkOwner;

    public function setActive(int $scaleId, bool $active, GradingCatalogue $catalogue): void
    {
        $scale = GradingScale::query()->findOrFail($scaleId);

        try {
            $catalogue->setScaleActive($scale, $active);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', $active ? "{$scale->name} is on." : "{$scale->name} is off: new tests can’t use it.");
    }

    public function delete(int $scaleId, GradingCatalogue $catalogue): void
    {
        $scale = GradingScale::query()->findOrFail($scaleId);

        try {
            $catalogue->deleteScale($scale);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', "{$scale->name} was deleted.");
    }

    public function render(): View
    {
        return view('livewire.testing.benchmarks.scales-page', [
            'scales' => GradingScale::query()->with('bands')->withCount('tests')->orderByDesc('active')->orderBy('name')->get(),
            'vocabulary' => GradeVocabularyTier::query()->ordered()->get(),
        ]);
    }
}
