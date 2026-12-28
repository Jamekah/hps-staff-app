{{--
    Result entry "By test": one test (station) at a time for everyone in the session, used standing
    up on a phone ("By sheet", SessionSheetsPage, follows the paper sheets instead). Numeric keypad, 44px targets, a save bar that stays on screen. Unsaved entries are kept
    on the device (resources/js/testing-drafts.js) and offered back after a reload.
--}}
@php
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $stepper = 'inline-flex h-11 shrink-0 items-center justify-center rounded-lg border border-ink-400 bg-white px-3 text-xs font-semibold uppercase tracking-label text-ink transition hover:bg-ink-100 disabled:opacity-30 sm:h-9';
    $cols = count($layout->fields) >= 3 ? 'grid-cols-3' : (count($layout->fields) === 2 ? 'grid-cols-2' : 'grid-cols-1 max-w-[9rem]');
    $outcome = function (array $side) use ($test) {
        return match (true) {
            $side['result'] === null => 'not done',
            $side['grade'] !== null => $side['result'].' '.$test->unit.' · '.$side['grade'].' · '.trans_choice(':count pt|:count pts', $side['score']),
            $side['flag'] === 'no_benchmark' => $side['result'].' '.$test->unit.' · not graded (no benchmark)',
            default => $side['result'].' '.$test->unit.' · not graded',
        };
    };
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-4xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id]) }}" wire:navigate class="{{ $link }}">← {{ $session->title }}</a>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $editable ? 'Enter results' : 'Results' }}</h2>
            <p class="text-sm text-ink-600">{{ $session->session_date->format('D j M Y') }} · {{ $campaign->team->name }}</p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            @include('livewire.testing.partials.results-tabs', ['current' => 'test'])
            @if ($editable)
                <x-testing.by-test-guide :guide-key="'hps.testing.byTestGuide:'.auth()->id()"
                    :sheets-url="route('testing.sessions.sheets', ['campaign' => $campaign->id, 'session' => $session->id])" />
            @endif
        </div>

        @if ($session->isFinalised())
            <div class="rounded-lg border-s-4 border-ink bg-ink-100 px-4 py-3 text-sm text-ink-800">
                This session is finalised: its results are read-only. An admin can reopen it for corrections.
            </div>
        @endif

        {{-- Station picker --}}
        <div class="hps-panel space-y-3 p-3 sm:p-4">
            <div class="flex items-end gap-2">
                <button type="button" wire:click="selectStation({{ $previous?->id ?? 0 }})" @disabled(! $previous) class="{{ $stepper }}" aria-label="Previous test">‹</button>
                <div class="min-w-0 flex-1">
                    <label for="station" class="hps-label">Test {{ $battery->search(fn ($option) => $option->id === $test->id) + 1 }} of {{ $battery->count() }}</label>
                    <select wire:model.live="testId" id="station"
                        class="mt-1 block min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-1.5 text-sm font-semibold text-ink focus:border-ink focus:ring-0 sm:min-h-9">
                        @foreach ($battery as $index => $option)
                            <option value="{{ $option->id }}">{{ $index + 1 }}. {{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" wire:click="selectStation({{ $next?->id ?? 0 }})" @disabled(! $next) class="{{ $stepper }}" aria-label="Next test">›</button>
            </div>
            <p class="text-xs text-ink-700">
                <span class="font-semibold text-ink">{{ $test->unit }} · {{ $test->trialSummary() }}@if ($test->bilateral) · left and right @endif · {{ $test->direction->label() }}.</span>
                Leave a trial blank if it was not done; 0 counts as a result. Up to 3 decimal places.
            </p>
        </div>

        <x-flash />
        <x-input-error :messages="$errors->get('results')" />

        <form wire:submit="save" wire:key="station-{{ $test->id }}" class="space-y-3"
            x-data="hpsResultDraft({ key: @js($draftKey), editable: @js($editable) })"
            x-on:input="changed()"
            x-on:results-saved.window="if ($event.detail?.testId === {{ $test->id }}) saved($event.detail)"
            x-on:beforeunload.window="if (unsaved > 0) { $event.preventDefault(); $event.returnValue = '' }">

            {{-- A draft left on this device by an earlier visit --}}
            <template x-if="offer">
                <div class="space-y-2 rounded-lg border-s-4 border-accent bg-accent-100 px-4 py-3 text-sm text-accent-800" role="status">
                    @if ($editable)
                        <p class="font-semibold">
                            This device has <span x-text="offer.count"></span> unsaved <span x-text="offer.count === 1 ? 'value' : 'values'"></span>
                            for {{ $test->name }} from <span x-text="savedAtLabel"></span>.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <x-primary-button type="button" x-on:click="restore()" class="min-h-11 sm:min-h-0">Restore them</x-primary-button>
                            <x-secondary-button type="button" x-on:click="discard()" class="min-h-11 sm:min-h-0">Discard</x-secondary-button>
                        </div>
                    @else
                        <p class="font-semibold">
                            This device has <span x-text="offer.count"></span> unsaved <span x-text="offer.count === 1 ? 'value' : 'values'"></span>
                            for {{ $test->name }} from <span x-text="savedAtLabel"></span>, but the session is finalised.
                            An admin can reopen it so they can be entered.
                        </p>
                    @endif
                </div>
            </template>

            @if ($participants->isEmpty())
                <p class="hps-panel p-6 text-center text-sm text-ink-600">No athletes in this session yet. Add them on the session page first.</p>
            @else
                <div class="hps-panel">
                    @foreach ($participants as $participant)
                        @php($stored = $graded->get($participant->id))
                        <div wire:key="entry-{{ $participant->id }}-{{ $test->id }}" class="hps-row space-y-2 px-3 py-3 first:border-t-0 sm:px-4">
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="min-w-0 truncate text-[13px] font-semibold text-ink">{{ $participant->athlete->full_name }}</span>
                                <span class="shrink-0 text-xs text-ink-600">{{ ucfirst($participant->athlete->gender->value) }}</span>
                            </div>

                            @foreach ($layout->sides as $side)
                                <div class="flex items-start gap-2">
                                    @if ($side !== 'N')
                                        <span class="w-10 shrink-0 pt-3 text-xs font-semibold text-ink-700 sm:pt-2">{{ \App\Grading\TrialLayout::sideLabel($side) }}</span>
                                    @endif
                                    <div class="grid min-w-0 flex-1 gap-2 {{ $cols }}">
                                        @foreach ($layout->fields as $field)
                                            @php($name = "entries.{$participant->id}.{$side}.{$field}")
                                            <div class="min-w-0">
                                                <input type="text" inputmode="decimal" autocomplete="off" enterkeyhint="next"
                                                    wire:model="{{ $name }}"
                                                    placeholder="{{ $layout->labels[$field] }}"
                                                    aria-label="{{ trim($participant->athlete->full_name.' '.\App\Grading\TrialLayout::sideLabel($side).' '.$layout->labels[$field]) }}"
                                                    @disabled(! $editable)
                                                    @class([
                                                        'block min-h-11 w-full rounded-lg border bg-surface px-2.5 py-1.5 text-base tabular-nums text-ink caret-accent placeholder:text-sm placeholder:text-ink-500 focus:ring-0 disabled:opacity-60 sm:min-h-9 sm:text-sm',
                                                        'border-accent focus:border-accent' => $errors->has($name),
                                                        'border-ink-400 focus:border-ink' => ! $errors->has($name),
                                                    ])>
                                                <x-input-error :messages="$errors->get($name)" class="mt-1" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach

                            @if ($stored)
                                <div class="flex flex-wrap gap-1 text-xs">
                                    @foreach ($stored->sides as $side)
                                        <span class="rounded-sm bg-ink-100 px-1.5 py-0.5 font-semibold text-ink-800">
                                            {{ $side['side'] === 'N' ? '' : \App\Grading\TrialLayout::sideLabel($side['side']).': ' }}{{ $outcome($side) }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($editable && $participants->isNotEmpty())
                {{-- Stays on screen while scrolling through athletes --}}
                <div class="sticky bottom-0 z-10 -mx-3 flex items-center justify-between gap-3 border-t border-ink-400 bg-paper/95 px-3 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                    <div class="min-w-0 text-xs font-semibold">
                        <span wire:offline class="block text-accent-700">Offline. Your entries are kept on this device.</span>
                        <span x-show="unsaved > 0" x-cloak class="block text-accent-700">
                            Unsaved changes (<span x-text="unsaved"></span>)
                        </span>
                        <span x-show="unsaved === 0 && ! offer" class="block text-ink-600">All saved</span>
                    </div>
                    <x-primary-button wire:loading.attr="disabled" wire:target="save" class="min-h-11 shrink-0 sm:min-h-0">
                        <span wire:loading.remove wire:target="save">Save {{ Str::limit($test->name, 22) }}</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </x-primary-button>
                </div>
            @endif
        </form>
    </div>
</div>
