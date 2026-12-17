<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\TestDefinition;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Benchmarks (the owner only): every test against Male and Female, each cell showing
 * its active version. A cell opens that test × gender's editor. Ported from the Hub's
 * SuperAdmin\Benchmarks without cohort management — HPS has exactly two cohorts.
 */
#[Layout('layouts.app')]
class BenchmarksPage extends Component
{
    use RequiresBenchmarkOwner;

    public function render(): View
    {
        return view('livewire.testing.benchmarks.benchmarks-page', [
            'cohorts' => Cohort::query()->ordered()->get(),
            'tests' => TestDefinition::query()
                ->with('gradingScale')
                ->orderByDesc('active')
                ->orderByRaw('category IS NULL')
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
            // Active version per "testId-cohortId".
            'active' => BenchmarkSet::query()
                ->active()
                ->get(['id', 'test_id', 'cohort_id', 'version'])
                ->keyBy(fn (BenchmarkSet $set) => $set->test_id.'-'.$set->cohort_id),
        ]);
    }
}
