{{--
    Create or edit a campaign: details, then the battery — the ordered tests every session uses.
    The catalogue beside it shows each test's guidance. The battery locks at the first session.
--}}
@php
    $field = 'mt-1 block min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-1.5 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0 sm:min-h-0';
    $iconButton = 'inline-flex h-11 w-11 items-center justify-center rounded-lg text-ink-700 transition hover:bg-ink-100 hover:text-ink disabled:opacity-30 disabled:hover:bg-transparent sm:h-8 sm:w-8';
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ $campaign ? route('testing.campaigns.show', $campaign) : route('testing.campaigns') }}" wire:navigate
                class="inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">
                ← {{ $campaign ? $campaign->name : 'Campaigns' }}
            </a>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $campaign ? 'Edit campaign' : 'New campaign' }}</h2>
        </div>

        <form wire:submit="save" class="space-y-4">
            <div @class(['grid items-start gap-4', 'lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]' => $editable, 'max-w-2xl' => ! $editable])>

                <div class="space-y-4">
                    {{-- Details --}}
                    <div class="hps-panel">
                        <div class="hps-panel-head">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Details</h3>
                        </div>
                        <div class="space-y-4 p-4">
                            <div>
                                <x-input-label for="campaign-team" value="Team" />
                                @if ($campaign)
                                    <p class="mt-1 text-sm font-semibold text-ink">{{ $campaign->team->name }}</p>
                                    <p class="text-xs text-ink-600">A campaign's team never changes.</p>
                                @elseif ($teams->isEmpty())
                                    <p class="mt-1 text-sm text-ink-700">
                                        There are no teams yet.
                                        <a href="{{ route('testing.teams') }}" wire:navigate class="font-semibold text-ink underline underline-offset-2">Create a team</a> first.
                                    </p>
                                @else
                                    <select wire:model="teamId" id="campaign-team" class="{{ $field }}">
                                        <option value="">Choose a team…</option>
                                        @foreach ($teams as $team)
                                            <option value="{{ $team->id }}">{{ $team->name }} · {{ $team->sport }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <x-input-error :messages="$errors->get('teamId')" class="mt-1" />
                            </div>

                            <div>
                                <x-input-label for="campaign-name" value="Name" />
                                <input wire:model="name" id="campaign-name" type="text" maxlength="150" autocomplete="off"
                                    placeholder="e.g. 2027 pre-season" class="{{ $field }}">
                                <x-input-error :messages="$errors->get('name')" class="mt-1" />
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <x-input-label for="campaign-context" value="Purpose (optional)" />
                                    <select wire:model="context" id="campaign-context" class="{{ $field }}">
                                        <option value="">—</option>
                                        @foreach ($contexts as $option)
                                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('context')" class="mt-1" />
                                </div>
                                <div>
                                    <x-input-label for="campaign-start" value="Start date (optional)" />
                                    <input wire:model="startDate" id="campaign-start" type="date" class="{{ $field }}">
                                    <x-input-error :messages="$errors->get('startDate')" class="mt-1" />
                                </div>
                            </div>

                            <div>
                                <x-input-label for="campaign-description" value="Notes (optional)" />
                                <textarea wire:model="description" id="campaign-description" rows="3" maxlength="2000"
                                    class="{{ $field }}"></textarea>
                                <x-input-error :messages="$errors->get('description')" class="mt-1" />
                            </div>
                        </div>
                    </div>

                    {{-- Battery --}}
                    <div class="hps-panel">
                        <div class="hps-panel-head">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Battery</h3>
                            <span class="hps-label">{{ count($batteryTests) }} / {{ $maxTests }}</span>
                        </div>
                        <div class="space-y-3 p-4">
                            <p class="text-xs text-ink-600">The tests, in order, that every session of this campaign uses.</p>

                            @unless ($editable)
                                <div class="rounded-lg border-s-4 border-ink bg-ink-100 px-3 py-2 text-xs text-ink-800">
                                    {{ $campaign?->battery_locked
                                        ? 'The battery is locked because testing has begun. It is shown read-only.'
                                        : 'This campaign is closed. Reopen it to change the battery.' }}
                                </div>
                            @endunless

                            <x-input-error :messages="$errors->get('battery')" />

                            <ol class="space-y-2">
                                @forelse ($batteryTests as $index => $test)
                                    <li wire:key="battery-{{ $test->id }}" class="flex items-center gap-2 rounded-lg border border-ink-400 bg-surface px-2 py-1.5">
                                        <span class="w-6 shrink-0 text-center text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                                        <div class="min-w-0 flex-1">
                                            <div class="truncate text-[13px] font-semibold text-ink">{{ $test->name }}</div>
                                            <div class="truncate text-xs text-ink-600">
                                                {{ $test->unit }} · {{ $test->trialSummary() }}@if ($test->bilateral) · left and right @endif
                                                @unless ($test->active) · no longer offered for new batteries @endunless
                                            </div>
                                        </div>
                                        @if ($editable)
                                            <div class="flex shrink-0">
                                                <button type="button" wire:click="moveTest({{ $index }}, -1)" @disabled($index === 0) class="{{ $iconButton }}" aria-label="Move {{ $test->name }} up">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 15l-6-6-6 6"/></svg>
                                                </button>
                                                <button type="button" wire:click="moveTest({{ $index }}, 1)" @disabled($index === count($batteryTests) - 1) class="{{ $iconButton }}" aria-label="Move {{ $test->name }} down">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>
                                                </button>
                                                <button type="button" wire:click="removeTest({{ $test->id }})" class="{{ $iconButton }} hover:!text-accent" aria-label="Remove {{ $test->name }}">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18"/><path d="M6 6l12 12"/></svg>
                                                </button>
                                            </div>
                                        @endif
                                    </li>
                                @empty
                                    <li class="rounded-lg border border-dashed border-ink-400 p-4 text-center text-sm text-ink-600">
                                        No tests yet. Add them from the catalogue.
                                    </li>
                                @endforelse
                            </ol>
                        </div>
                    </div>
                </div>

                {{-- Catalogue --}}
                @if ($editable)
                    <div class="hps-panel">
                        <div class="hps-panel-head gap-3">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Test catalogue</h3>
                            <select wire:model.live="category" aria-label="Category"
                                class="min-h-11 w-44 rounded-lg border border-ink-400 bg-surface px-2.5 py-1 text-sm text-ink focus:border-ink focus:ring-0 sm:min-h-0">
                                <option value="">All categories</option>
                                @foreach ($categories as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        </div>

                        <ul>
                            @foreach ($catalogue as $test)
                                @php
                                    $chosen = in_array($test->id, $battery, true);
                                    $hasGuidance = $test->description || $test->instructions || $test->video_tutorial_url || $test->sample_image_path;
                                @endphp
                                <li wire:key="catalogue-{{ $test->id }}" class="hps-row p-3.5 first:border-t-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="text-[13px] font-semibold text-ink">{{ $test->name }}</div>
                                            <div class="text-xs text-ink-600">
                                                @if ($test->category){{ $test->category }} · @endif{{ $test->unit }} · {{ $test->trialSummary() }}@if ($test->bilateral) · left and right @endif · {{ $test->direction->label() }}
                                            </div>
                                        </div>
                                        @if ($chosen)
                                            <span class="inline-flex min-h-11 shrink-0 items-center text-[11px] font-semibold uppercase tracking-label text-ink-500 sm:min-h-0 sm:py-1.5">In battery</span>
                                        @else
                                            <button type="button" wire:click="addTest({{ $test->id }})" @disabled(count($battery) >= $maxTests)
                                                class="inline-flex min-h-11 shrink-0 items-center rounded-lg border border-ink-400 px-3 text-[11px] font-semibold uppercase tracking-label text-ink transition hover:bg-ink-100 disabled:opacity-40 sm:min-h-0 sm:py-1.5">
                                                + Add
                                            </button>
                                        @endif
                                    </div>

                                    @if ($hasGuidance)
                                        <details class="mt-2 rounded-lg bg-ink-100 px-3 py-2 text-sm">
                                            <summary class="flex min-h-11 cursor-pointer items-center text-xs font-semibold text-ink-800 sm:min-h-0">Guidance</summary>
                                            <div class="mt-2 space-y-3 pb-1">
                                                @if ($test->description)
                                                    <div>
                                                        <div class="hps-label">What it measures</div>
                                                        <p class="whitespace-pre-line break-words text-ink-900">{{ $test->description }}</p>
                                                    </div>
                                                @endif
                                                @if ($test->instructions)
                                                    <div>
                                                        <div class="hps-label">How to run it</div>
                                                        <p class="whitespace-pre-line break-words text-ink-900">{{ $test->instructions }}</p>
                                                    </div>
                                                @endif
                                                @if ($test->sample_image_path)
                                                    <img src="{{ \App\Testing\TestGuidanceImage::url($test) }}" alt="Sample image for {{ $test->name }}" loading="lazy"
                                                        class="max-h-56 rounded-lg border border-ink-200 bg-white">
                                                @endif
                                                @if ($test->video_tutorial_url)
                                                    <a href="{{ $test->video_tutorial_url }}" target="_blank" rel="noopener noreferrer"
                                                        class="inline-flex min-h-11 items-center font-semibold text-ink underline underline-offset-2 sm:min-h-0">Watch the video tutorial</a>
                                                @endif
                                            </div>
                                        </details>
                                    @else
                                        <p class="mt-1 text-xs text-ink-500">No guidance yet.</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="sticky bottom-0 z-10 -mx-3 flex items-center justify-end gap-2 border-t border-ink-400 bg-paper/95 px-3 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                <a href="{{ $campaign ? route('testing.campaigns.show', $campaign) : route('testing.campaigns') }}" wire:navigate
                    class="inline-flex min-h-11 items-center px-3 text-xs font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">Cancel</a>
                <x-primary-button wire:loading.attr="disabled" wire:target="save" class="min-h-11 sm:min-h-0">
                    {{ $campaign ? 'Save changes' : 'Create campaign' }}
                </x-primary-button>
            </div>
        </form>
    </div>
</div>
