{{--
    Testing → Benchmarks → History (owner only): the Testing log in plain words, newest first.
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>

        @include('livewire.testing.partials.tabs', ['current' => 'benchmarks'])
        @include('livewire.testing.benchmarks.partials.tabs', ['current' => 'history'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">History</h3>
                <div class="hps-segment" role="tablist" aria-label="Which entries">
                    @foreach (['catalogue' => 'Catalogue', 'all' => 'Everything'] as $value => $label)
                        <button type="button" role="tab" wire:click="$set('show', '{{ $value }}')" aria-selected="{{ $show === $value ? 'true' : 'false' }}"
                            @class([
                                'min-h-11 border-s border-ink-400 px-3 text-[11px] font-semibold uppercase tracking-label first:border-s-0 sm:min-h-0 sm:py-1.5',
                                'bg-ink text-white' => $show === $value,
                                'text-ink-700 hover:bg-ink-100' => $show !== $value,
                            ])>{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            @forelse ($entries as $entry)
                @php($about = $described[$entry->id])
                <div wire:key="entry-{{ $entry->id }}" class="hps-row space-y-1.5 px-3.5 py-3 first:border-t-0">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="text-[13px] font-semibold text-ink">{{ $about['title'] }}</span>
                        <span class="text-xs tabular-nums text-ink-600">{{ $entry->created_at->timezone(config('app.timezone'))->format('j M Y, H:i') }}</span>
                    </div>
                    <div class="text-xs text-ink-600">{{ $entry->actor?->name ?? 'The system' }}</div>
                    @if ($about['note'])
                        <p class="text-xs italic text-ink-700">“{{ $about['note'] }}”</p>
                    @endif

                    @foreach ($about['changes'] as $change)
                        <div class="grid gap-1 text-xs sm:grid-cols-[9rem_minmax(0,1fr)_1rem_minmax(0,1fr)] sm:items-start">
                            <span class="font-semibold text-ink-700">{{ $change['field'] }}</span>
                            @foreach (['from', 'to'] as $side)
                                @if ($side === 'to') <span class="hidden text-ink-500 sm:block">→</span> @endif
                                <div @class(['min-w-0 break-words', 'text-ink-600 line-through decoration-ink-400' => $side === 'from', 'text-ink' => $side === 'to'])>
                                    @if (is_array($change[$side]))
                                        @foreach ($change[$side] as $line) <div>{{ $line }}</div> @endforeach
                                    @else
                                        {{ $change[$side] }}
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach

                    @if ($about['bands'] !== [] && $about['changes'] === [])
                        <details class="text-xs">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-ink-700 sm:min-h-0">Bands</summary>
                            @foreach ($about['bands'] as $line) <div class="text-ink">{{ $line }}</div> @endforeach
                        </details>
                    @endif
                </div>
            @empty
                <p class="px-3.5 py-4 text-sm text-ink-600">Nothing yet.</p>
            @endforelse

            @if ($entries->hasPages())
                <div class="border-t border-ink-200 px-3.5 py-3">{{ $entries->links() }}</div>
            @endif
        </div>
    </div>
</div>
