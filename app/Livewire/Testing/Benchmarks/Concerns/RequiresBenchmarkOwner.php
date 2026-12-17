<?php

namespace App\Livewire\Testing\Benchmarks\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * Re-checks manage-benchmarks (the owner alone) on EVERY Livewire request to the component — the
 * first render and every later update — on top of the route middleware and the catalogue
 * services' own check. Anyone else gets a 403.
 */
trait RequiresBenchmarkOwner
{
    public function bootRequiresBenchmarkOwner(): void
    {
        Gate::authorize('manage-benchmarks');
    }
}
