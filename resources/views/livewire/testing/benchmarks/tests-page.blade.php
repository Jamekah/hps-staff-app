{{--
    Testing → Benchmarks → Tests (owner only): the catalogue. Built-in tests can be switched off,
    never deleted.
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>
            <a href="{{ route('testing.benchmarks.tests.create') }}" wire:navigate
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-ink px-4 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-ink-800 sm:min-h-0 sm:py-2.5">+ New test</a>
        </div>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'benchmarks'])
        @include('livewire.testing.benchmarks.partials.tabs', ['current' => 'tests'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Tests</h3>
                <span class="hps-label">{{ $tests->where('active', true)->count() }} on · {{ $tests->where('active', false)->count() }} off</span>
            </div>

            @foreach ($tests as $test)
                <div wire:key="test-{{ $test->id }}" class="hps-row flex flex-wrap items-center gap-x-3 gap-y-1 px-3.5 py-2 first:border-t-0">
                    <a href="{{ route('testing.benchmarks.tests.edit', $test->id) }}" wire:navigate class="min-h-11 min-w-0 flex-1 py-1 sm:min-h-0">
                        <span class="block truncate text-[13px] font-semibold text-ink">
                            {{ $test->name }}
                            @unless ($test->active) <span class="ms-1 rounded-sm border border-ink-400 px-1 text-[10px] font-semibold uppercase tracking-label text-ink-700">Off</span> @endunless
                        </span>
                        <span class="block truncate text-xs text-ink-600">
                            {{ $test->category ?? 'No category' }} · {{ $test->unit }} · {{ $test->trialSummary() }} · {{ $test->gradingScale->name }}
                            @if ($test->description || $test->instructions || $test->video_tutorial_url || $test->sample_image_path) · guidance @endif
                        </span>
                    </a>
                    <div class="flex shrink-0 items-center gap-2">
                        <button type="button" wire:click="setActive({{ $test->id }}, {{ $test->active ? 'false' : 'true' }})"
                            class="inline-flex min-h-11 items-center rounded-lg border border-ink-400 px-3 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:bg-ink-100 sm:min-h-0 sm:py-1.5">
                            {{ $test->active ? 'Switch off' : 'Switch on' }}
                        </button>
                        @unless ($test->is_system)
                            <button type="button" wire:click="delete({{ $test->id }})" wire:confirm="Delete {{ $test->name }}? This can’t be undone."
                                class="inline-flex min-h-11 items-center rounded-lg px-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-accent-700 sm:min-h-0 sm:py-1.5">
                                Delete
                            </button>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
