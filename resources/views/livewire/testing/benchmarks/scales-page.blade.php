{{--
    Testing → Benchmarks → Scales (owner only). Grade names and colours are read-only: a grade
    colour may only mean its grade, and appears here only beside its name.
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>
            <a href="{{ route('testing.benchmarks.scales.create') }}" wire:navigate
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-ink px-4 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-ink-800 sm:min-h-0 sm:py-2.5">+ New scale</a>
        </div>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'benchmarks'])
        @include('livewire.testing.benchmarks.partials.tabs', ['current' => 'scales'])

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Grading scales</h3>
                    <span class="hps-label">{{ $scales->count() }}</span>
                </div>
                @foreach ($scales as $scale)
                    <div wire:key="scale-{{ $scale->id }}" class="hps-row flex flex-wrap items-center gap-x-3 gap-y-1 px-3.5 py-2 first:border-t-0">
                        <a href="{{ route('testing.benchmarks.scales.edit', $scale->id) }}" wire:navigate class="min-h-11 min-w-0 flex-1 py-1 sm:min-h-0">
                            <span class="block truncate text-[13px] font-semibold text-ink">
                                {{ $scale->name }}
                                @unless ($scale->active) <span class="ms-1 rounded-sm border border-ink-400 px-1 text-[10px] font-semibold uppercase tracking-label text-ink-700">Off</span> @endunless
                            </span>
                            <span class="block truncate text-xs text-ink-600">
                                {{ $scale->score_max === null ? 'Labels only' : 'Up to '.$scale->score_max.' pts' }} ·
                                {{ $scale->bands->pluck('label')->implode(', ') }}
                            </span>
                            <span class="block text-xs text-ink-600">{{ $scale->tests_count }} {{ $scale->tests_count === 1 ? 'test' : 'tests' }}</span>
                        </a>
                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button" wire:click="setActive({{ $scale->id }}, {{ $scale->active ? 'false' : 'true' }})"
                                class="inline-flex min-h-11 items-center rounded-lg border border-ink-400 px-3 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:bg-ink-100 sm:min-h-0 sm:py-1.5">
                                {{ $scale->active ? 'Switch off' : 'Switch on' }}
                            </button>
                            @unless ($scale->is_system)
                                <button type="button" wire:click="delete({{ $scale->id }})" wire:confirm="Delete {{ $scale->name }}? This can’t be undone."
                                    class="inline-flex min-h-11 items-center rounded-lg px-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-accent-700 sm:min-h-0 sm:py-1.5">
                                    Delete
                                </button>
                            @endunless
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Grades</h3>
                    <span class="hps-label">fixed</span>
                </div>
                <ol>
                    @foreach ($vocabulary as $tier)
                        <li wire:key="tier-{{ $tier->id }}" class="hps-row flex min-h-11 items-center gap-2.5 px-3.5 py-2 first:border-t-0">
                            <span class="inline-block size-3 shrink-0 rounded-sm" style="background-color: {{ $tier->colour }}"></span>
                            <span class="text-[13px] font-semibold text-ink">{{ $tier->label }}</span>
                            <span class="ms-auto text-xs tabular-nums text-ink-600">{{ $tier->ordinal }}</span>
                        </li>
                    @endforeach
                </ol>
                <p class="border-t border-ink-200 px-3.5 py-2.5 text-xs text-ink-600">
                    Worst (1) to best (7). Grade names and colours are fixed, so a colour always means the same grade.
                </p>
            </div>
        </div>
    </div>
</div>
