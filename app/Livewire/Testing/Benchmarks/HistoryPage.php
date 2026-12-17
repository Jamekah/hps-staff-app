<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\AuditLog;
use App\Models\TestDefinition;
use App\Testing\AuditHistory;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Testing → Benchmarks → History (the owner only): the Testing log, newest first — who changed
 * what, old → new, and when. Catalogue changes by default; "Everything" adds finalising,
 * reopening and report downloads. Read-only: the log is append-only.
 */
#[Layout('layouts.app')]
class HistoryPage extends Component
{
    use RequiresBenchmarkOwner, WithPagination;

    /** 'catalogue' | 'all' */
    #[Url(except: 'catalogue')]
    public string $show = 'catalogue';

    public function updatedShow(): void
    {
        $this->show = $this->show === 'all' ? 'all' : 'catalogue';
        $this->resetPage();
    }

    public function render(): View
    {
        $entries = AuditLog::query()
            ->with('actor')
            ->when($this->show !== 'all', fn ($query) => $query->whereIn('action', AuditHistory::CATALOGUE_ACTIONS))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        $testNames = TestDefinition::query()->pluck('name', 'key')->all();

        return view('livewire.testing.benchmarks.history-page', [
            'entries' => $entries,
            'described' => $entries->getCollection()->mapWithKeys(fn (AuditLog $entry) => [$entry->id => AuditHistory::describe($entry, $testNames)]),
        ]);
    }
}
