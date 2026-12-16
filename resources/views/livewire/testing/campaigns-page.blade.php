{{--
    Testing → Campaigns. Active campaigns first; closed ones are kept, read-only, behind a toggle.
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div class="flex items-center justify-between gap-3">
            <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>
            <a href="{{ route('testing.campaigns.create') }}" wire:navigate class="hidden sm:inline-flex inline-flex items-center justify-center gap-1.5 rounded-lg bg-accent px-4 py-2.5 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-accent-600 active:bg-accent-700 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">+ New campaign</a>
        </div>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'campaigns'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Active campaigns</h3>
                <span class="hps-label">{{ $active->count() }}</span>
            </div>

            <div class="border-b border-ink-200 p-3 sm:p-4">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search campaigns or teams…"
                    aria-label="Search campaigns"
                    class="min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0 sm:min-h-0 sm:w-80">
            </div>

            @forelse ($active as $campaign)
                @include('livewire.testing.partials.campaign-row', ['campaign' => $campaign])
            @empty
                <p class="p-6 text-center text-sm text-ink-600">
                    @if (trim($search) !== '')
                        No active campaigns match that search.
                    @else
                        No campaigns yet. A campaign is one team's programme of testing: pick the tests once, then run sessions.
                    @endif
                </p>
            @endforelse
        </div>

        @if ($closedCount > 0)
            <div class="hps-panel">
                <button type="button" wire:click="$toggle('showClosed')"
                    class="hps-panel-head min-h-11 w-full text-start transition hover:bg-ink-100" aria-expanded="{{ $showClosed ? 'true' : 'false' }}">
                    <span class="text-sm font-bold tracking-tight text-ink">Closed campaigns</span>
                    <span class="hps-label">{{ $showClosed ? 'Hide' : 'Show' }} · {{ $closedCount }}</span>
                </button>

                @if ($showClosed)
                    @forelse ($closed as $campaign)
                        @include('livewire.testing.partials.campaign-row', ['campaign' => $campaign])
                    @empty
                        <p class="p-6 text-center text-sm text-ink-600">No closed campaigns match that search.</p>
                    @endforelse
                @endif
            </div>
        @endif

        <a href="{{ route('testing.campaigns.create') }}" wire:navigate class="flex w-full !justify-start py-4 sm:hidden inline-flex items-center justify-center gap-1.5 rounded-lg bg-accent px-4 py-2.5 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-accent-600 active:bg-accent-700 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">+ New campaign</a>
    </div>
</div>
