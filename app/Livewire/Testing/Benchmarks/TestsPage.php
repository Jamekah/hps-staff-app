<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\TestDefinition;
use App\Testing\Catalogue\TestCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Benchmarks → Tests (the owner only): the test catalogue. Switch a test off to hide it
 * from new batteries; delete one only if the owner made it and nothing uses it. Ported from the
 * Hub's SuperAdmin\TestDefinitions.
 */
#[Layout('layouts.app')]
class TestsPage extends Component
{
    use RequiresBenchmarkOwner;

    public function setActive(int $testId, bool $active, TestCatalogue $catalogue): void
    {
        $test = TestDefinition::query()->findOrFail($testId);

        try {
            $catalogue->setActive($test, $active);
        } catch (ValidationException $exception) {
            session()->flash('error', "{$test->name} can’t be switched on: ".collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', $active
            ? "{$test->name} is on: it can be added to new campaigns."
            : "{$test->name} is off: it can’t be added to new campaigns. Campaigns that use it keep it.");
    }

    public function delete(int $testId, TestCatalogue $catalogue): void
    {
        $test = TestDefinition::query()->findOrFail($testId);

        try {
            $catalogue->delete($test);
        } catch (ValidationException $exception) {
            session()->flash('error', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        session()->flash('status', "{$test->name} was deleted.");
    }

    public function render(): View
    {
        return view('livewire.testing.benchmarks.tests-page', [
            'tests' => TestDefinition::query()
                ->with('gradingScale')
                ->orderByDesc('active')
                ->orderByRaw('category IS NULL')
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
        ]);
    }
}
