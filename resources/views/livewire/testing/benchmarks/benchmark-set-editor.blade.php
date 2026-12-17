{{--
    One test × gender's benchmark (owner only): publish a new version, or copy an earlier one
    back into the form to restore it. Grade colours appear only as a swatch beside each grade name.
--}}
@php
    $field = 'block w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm tabular-nums text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0';
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $colours = app(\App\Charts\TestingCharts::class);
    $range = fn (?string $lo, ?string $hi) => match (true) {
        $lo === null && $hi === null => 'any result',
        $lo === null => 'below '.$hi,
        $hi === null => $lo.' or more',
        default => $lo.' to under '.$hi,
    };
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.benchmarks') }}" wire:navigate class="{{ $link }}">← All benchmarks</a>
            <h2 class="mt-1 break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $test->name }} · {{ $cohort->label() }}</h2>
            <p class="text-sm text-ink-600">
                {{ $test->unit }} · {{ $test->direction->label() }} · {{ $test->gradingScale->name }} ·
                {{ $active ? 'version '.$active->version.' in use' : 'no benchmark yet' }}
            </p>
        </div>

        <x-flash />

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">

            {{-- The form --}}
            <form wire:submit="save" class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">{{ $active ? 'New version ('.$nextVersion.')' : 'Version '.$nextVersion }}</h3>
                    @if ($filledFrom)
                        <span class="hps-label">from v{{ $filledFrom }}</span>
                    @endif
                </div>

                <div class="space-y-3 p-3.5">
                    <p class="text-xs text-ink-700">
                        A result is in a band from its “From” up to, but not including, its “To”. Leave the lowest band’s From and the highest
                        band’s To blank: they are open-ended. Each To must equal the next band’s From. Values in {{ $test->unit }}, up to 3 decimal places.
                    </p>

                    @error('bands') <p class="text-xs font-semibold text-accent-700">{{ $message }}</p> @enderror

                    <div class="grid grid-cols-[minmax(0,1fr)_5.5rem_5.5rem] items-end gap-x-2 gap-y-1 sm:grid-cols-[minmax(0,1fr)_7rem_7rem]">
                        <span class="hps-label">Grade (lowest results first)</span>
                        <span class="hps-label">From (≥)</span>
                        <span class="hps-label">To (&lt;)</span>

                        @foreach ($rows as $index => $row)
                            <div wire:key="row-{{ $index }}" class="flex min-h-11 items-center gap-2 border-t border-ink-200 pt-1">
                                <span class="inline-block size-2.5 shrink-0 rounded-sm" style="background-color: {{ $colours->gradeColour($row['label']) }}"></span>
                                <span class="min-w-0">
                                    <span class="block truncate text-[13px] font-semibold text-ink">{{ $row['label'] }}</span>
                                    <span class="block text-xs text-ink-600">{{ $row['score'] }} {{ (int) $row['score'] === 1 ? 'pt' : 'pts' }}</span>
                                </span>
                            </div>
                            <div class="border-t border-ink-200 pt-1">
                                <input type="text" inputmode="decimal" wire:model="rows.{{ $index }}.lo" aria-label="{{ $row['label'] }} from"
                                    placeholder="{{ $index === 0 ? 'open' : '' }}" class="{{ $field }}">
                            </div>
                            <div class="border-t border-ink-200 pt-1">
                                <input type="text" inputmode="decimal" wire:model="rows.{{ $index }}.hi" aria-label="{{ $row['label'] }} to"
                                    placeholder="{{ $loop->last ? 'open' : '' }}" class="{{ $field }}">
                            </div>
                            @if ($errors->has("rows.$index.lo") || $errors->has("rows.$index.hi") || $errors->has("rows.$index.label") || $errors->has("rows.$index.score"))
                                <p class="col-span-3 text-xs font-semibold text-accent-700">
                                    {{ $errors->first("rows.$index.lo") ?: ($errors->first("rows.$index.hi") ?: ($errors->first("rows.$index.label") ?: $errors->first("rows.$index.score"))) }}
                                </p>
                            @endif
                        @endforeach
                    </div>

                    <div>
                        <x-input-label for="bench-note" value="Note (optional, kept with the version)" />
                        <input id="bench-note" type="text" wire:model="note" maxlength="500" class="mt-1 {{ $field }}">
                        <x-input-error :messages="$errors->get('note')" class="mt-1" />
                    </div>

                    <x-dark-button type="submit" class="min-h-11 w-full justify-center sm:min-h-0 sm:w-auto"
                        wire:confirm="Publish version {{ $nextVersion }}? New campaigns will grade {{ $test->name }} ({{ $cohort->label() }}) with it. Campaigns already started keep their versions.">
                        Publish version {{ $nextVersion }}
                    </x-dark-button>
                </div>
            </form>

            {{-- Versions --}}
            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Versions</h3>
                    <span class="hps-label">{{ $history->count() }}</span>
                </div>
                @forelse ($history as $set)
                    <details wire:key="version-{{ $set->id }}" class="hps-row first:border-t-0" @if ($set->isActive()) open @endif>
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-3.5 py-2">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-semibold text-ink">Version {{ $set->version }}</span>
                                <span class="block truncate text-xs text-ink-600">
                                    {{ $set->created_at?->format('j M Y') }}{{ $set->creator ? ' · '.$set->creator->name : ' · set up by the system' }}
                                    @if ($set->superseded_at) · replaced {{ $set->superseded_at->format('j M Y') }} @endif
                                </span>
                            </span>
                            <span @class([
                                'shrink-0 rounded-sm px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-label',
                                'bg-ink text-white' => $set->isActive(),
                                'border border-ink-400 text-ink-700' => ! $set->isActive(),
                            ])>{{ $set->isActive() ? 'In use' : 'Replaced' }}</span>
                        </summary>
                        <div class="space-y-2 px-3.5 pb-3">
                            @if ($set->note)
                                <p class="text-xs italic text-ink-700">{{ $set->note }}</p>
                            @endif
                            <table class="w-full text-xs">
                                @foreach ($set->bands as $band)
                                    <tr class="border-t border-ink-200">
                                        <td class="py-1.5 pe-2">
                                            <span class="me-1 inline-block size-2 rounded-sm align-middle" style="background-color: {{ $colours->gradeColour($band->label) }}"></span>
                                            <span class="font-semibold text-ink">{{ $band->label }}</span>
                                        </td>
                                        <td class="py-1.5 pe-2 text-ink-700">{{ $band->score }} pts</td>
                                        <td class="py-1.5 text-end tabular-nums text-ink-700">{{ $range($band->lowerBound(), $band->upperBound()) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                            <button type="button" wire:click="copyVersion({{ $set->id }})"
                                class="inline-flex min-h-11 items-center rounded-lg border border-ink-400 px-3 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:bg-ink-100 hover:text-ink sm:min-h-0 sm:py-1.5">
                                Copy this version into the form
                            </button>
                        </div>
                    </details>
                @empty
                    <p class="px-3.5 py-4 text-sm text-ink-600">No versions yet. Fill in the bands and publish version 1.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
