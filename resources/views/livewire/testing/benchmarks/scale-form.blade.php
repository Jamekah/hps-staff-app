{{--
    Create or edit a grading scale (owner only). Bands run worst first. Master-vocabulary scales
    pick their band names from the fixed grades; qualitative scales name their own.
--}}
@php
    $field = 'mt-1 block w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0';
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $small = 'inline-flex size-11 items-center justify-center rounded-lg border border-ink-300 text-ink-700 transition hover:bg-ink-100 disabled:opacity-30 sm:size-8';
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-3xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.benchmarks.scales') }}" wire:navigate class="{{ $link }}">← All scales</a>
            <h2 class="mt-1 break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $scaleId ? $name : 'New scale' }}</h2>
            @if ($isSystem)
                <p class="text-sm text-ink-600">A built-in scale: its type is fixed, and it can be switched off but not deleted.</p>
            @endif
        </div>

        <form wire:submit="save" class="hps-panel">
            <div class="grid gap-3 p-3.5 sm:grid-cols-2">
                <div>
                    <x-input-label for="scale-name" value="Name" />
                    <input id="scale-name" type="text" wire:model="name" maxlength="100" class="{{ $field }}">
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="scale-key" value="Key (never changes)" />
                    <input id="scale-key" type="text" wire:model="key" maxlength="50" placeholder="e.g. standard_5" @disabled($scaleId)
                        class="{{ $field }} disabled:bg-ink-100 disabled:text-ink-600">
                    <x-input-error :messages="$errors->get('key')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="scale-type" value="Band names" />
                    <select id="scale-type" wire:model.live="type" @disabled($isSystem) class="{{ $field }} disabled:bg-ink-100">
                        @foreach ($types as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('type')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="scale-max" value="Maximum points (blank: labels only)" />
                    <input id="scale-max" type="number" inputmode="numeric" min="1" wire:model.live.debounce.400ms="scoreMax" class="{{ $field }}">
                    <x-input-error :messages="$errors->get('scoreMax')" class="mt-1" />
                </div>
                <label class="flex min-h-11 items-center gap-2 text-sm text-ink sm:col-span-2 sm:min-h-0">
                    <input type="checkbox" wire:model="active" class="size-5 rounded border-ink-400 text-ink focus:ring-ink"> On (new tests can use it)
                </label>
                <x-input-error :messages="$errors->get('active')" class="sm:col-span-2" />
            </div>

            <div class="space-y-2 border-t border-ink-200 p-3.5">
                <div class="hps-label">Bands (worst first)</div>
                @if ($awardsPoints)
                    <p class="text-xs text-ink-600">Each band needs a different score from 1 to the maximum, rising towards the best band.</p>
                @endif
                <x-input-error :messages="$errors->get('bands')" />

                @foreach ($bands as $index => $band)
                    <div wire:key="band-{{ $index }}" class="flex items-start gap-2">
                        <span class="w-5 shrink-0 pt-3.5 text-end text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            @if ($isMasterOrdinal)
                                <select wire:model="bands.{{ $index }}.label" aria-label="Band {{ $index + 1 }} grade" class="{{ $field }}">
                                    <option value="">Choose a grade…</option>
                                    @foreach ($vocabulary as $tier)
                                        <option value="{{ $tier->label }}">{{ $tier->label }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input type="text" wire:model="bands.{{ $index }}.label" maxlength="50" aria-label="Band {{ $index + 1 }} name" class="{{ $field }}">
                            @endif
                            <x-input-error :messages="$errors->get('bands.'.$index.'.label')" class="mt-1" />
                        </div>
                        @if ($awardsPoints)
                            <div class="w-20 shrink-0">
                                <input type="number" inputmode="numeric" min="1" wire:model="bands.{{ $index }}.score" aria-label="Band {{ $index + 1 }} points" placeholder="pts" class="{{ $field }}">
                                <x-input-error :messages="$errors->get('bands.'.$index.'.score')" class="mt-1" />
                            </div>
                        @endif
                        <div class="flex shrink-0 gap-1 pt-1">
                            <button type="button" wire:click="moveBand({{ $index }}, -1)" @disabled($loop->first) class="{{ $small }}" aria-label="Move band {{ $index + 1 }} towards worst">↑</button>
                            <button type="button" wire:click="moveBand({{ $index }}, 1)" @disabled($loop->last) class="{{ $small }}" aria-label="Move band {{ $index + 1 }} towards best">↓</button>
                            <button type="button" wire:click="removeBand({{ $index }})" class="{{ $small }}" aria-label="Remove band {{ $index + 1 }}">×</button>
                        </div>
                    </div>
                @endforeach

                <button type="button" wire:click="addBand" class="{{ $link }}">+ Add band</button>
            </div>

            <div class="flex flex-wrap items-center gap-3 border-t border-ink-200 p-3.5">
                <x-dark-button type="submit" class="min-h-11 w-full justify-center sm:min-h-0 sm:w-auto">{{ $scaleId ? 'Save scale' : 'Add scale' }}</x-dark-button>
                <a href="{{ route('testing.benchmarks.scales') }}" wire:navigate class="{{ $link }}">Cancel</a>
            </div>
        </form>
    </div>
</div>
