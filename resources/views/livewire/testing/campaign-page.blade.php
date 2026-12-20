{{--
    One campaign: its sessions and its battery. A new session locks the battery for good.
--}}
@php
    $field = 'mt-1 block min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-1.5 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0 sm:min-h-0';
    $chip = 'inline-block rounded-sm border border-ink-400 px-1.5 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-label text-ink-700';
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.campaigns') }}" wire:navigate class="{{ $link }}">← Campaigns</a>
            <div class="mt-1 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $campaign->name }}</h2>
                    <p class="text-sm text-ink-600">
                        <a href="{{ route('testing.teams.show', $campaign->team) }}" wire:navigate class="font-semibold text-ink-800 underline-offset-2 hover:underline">{{ $campaign->team->name }}</a>
                        @if ($campaign->context) · {{ $campaign->context->label() }} @endif
                        @if ($campaign->start_date) · from {{ $campaign->start_date->format('j M Y') }} @endif
                        @unless ($campaign->isActive())
                            <span class="ms-1 {{ $chip }}">Closed</span>
                        @endunless
                        @if ($campaign->team->trashed())
                            <span class="ms-1 {{ $chip }}">Team archived</span>
                        @endif
                    </p>
                </div>
                @if ($canAddSession)
                    <x-primary-button wire:click="openSessionSheet" type="button" class="hidden sm:inline-flex">+ New session</x-primary-button>
                @endif
            </div>
        </div>

        <x-flash />

        @if ($campaign->description)
            <p class="whitespace-pre-line break-words text-sm text-ink-800">{{ $campaign->description }}</p>
        @endif

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">

            {{-- Sessions --}}
            <div class="space-y-2">
                <div class="hps-panel">
                    <div class="hps-panel-head">
                        <h3 class="text-sm font-bold tracking-tight text-ink">Sessions</h3>
                        @if ($hasFinalised)
                            <a href="{{ route('testing.campaigns.progression', $campaign) }}" wire:navigate class="{{ $link }}">Progression →</a>
                        @else
                            <span class="hps-label">{{ $sessions->count() }}</span>
                        @endif
                    </div>

                    @forelse ($sessions as $session)
                        <a wire:key="session-{{ $session->id }}" href="{{ route('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id]) }}" wire:navigate
                            class="hps-row flex min-h-11 items-center justify-between gap-3 p-3.5 transition first:border-t-0 hover:bg-ink-100">
                            <span class="min-w-0">
                                <span class="block truncate text-[13px] font-semibold text-ink">{{ $session->title }}</span>
                                <span class="block truncate text-xs text-ink-600">
                                    {{ $session->session_date->format('D j M Y') }} · {{ $session->active_participants_count }} {{ Str::plural('athlete', $session->active_participants_count) }}
                                </span>
                            </span>
                            <span @class([
                                'shrink-0 rounded-sm px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-label',
                                'bg-ink text-white' => $session->isFinalised(),
                                'border border-ink-400 text-ink-700' => ! $session->isFinalised(),
                            ])>{{ $session->status->label() }}</span>
                        </a>
                    @empty
                        <p class="p-6 text-center text-sm text-ink-600">
                            @if ($campaign->tests->isEmpty())
                                Add tests to the battery before the first session.
                            @elseif ($canAddSession)
                                No sessions yet. The first session locks the battery.
                            @else
                                No sessions.
                            @endif
                        </p>
                    @endforelse
                </div>

                @if ($canAddSession)
                    <x-primary-button wire:click="openSessionSheet" type="button" class="w-full justify-start py-4 sm:hidden">+ New session</x-primary-button>
                @endif
            </div>

            {{-- Battery --}}
            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Battery</h3>
                    <span class="hps-label">{{ $campaign->battery_locked ? 'Locked' : 'Not locked yet' }} · {{ $campaign->tests->count() }}</span>
                </div>
                <ol>
                    @forelse ($campaign->tests as $index => $test)
                        <li wire:key="test-{{ $test->id }}" class="hps-row flex gap-3 px-3.5 py-2.5 first:border-t-0">
                            <span class="w-5 shrink-0 text-end text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                            <span class="min-w-0">
                                <span class="block text-[13px] font-semibold text-ink">{{ $test->name }}</span>
                                <span class="block text-xs text-ink-600">{{ $test->unit }} · {{ $test->trialSummary() }}@if ($test->bilateral) · left and right @endif</span>
                            </span>
                        </li>
                    @empty
                        <li class="p-6 text-center text-sm text-ink-600">No tests yet.</li>
                    @endforelse
                </ol>
                @if ($canUpdate)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t-2 border-ink px-3.5 py-2">
                        <a href="{{ route('testing.campaigns.edit', $campaign) }}" wire:navigate class="{{ $link }}">
                            {{ $campaign->batteryEditable() ? 'Edit details and battery' : 'Edit details' }}
                        </a>
                        @if ($campaign->isActive())
                            <button type="button" wire:click="setStatus('closed')"
                                wire:confirm="Close {{ $campaign->name }}? It is kept, read-only, and can be reopened."
                                class="{{ $link }}">Close campaign</button>
                        @else
                            <button type="button" wire:click="setStatus('active')" class="{{ $link }}">Reopen campaign</button>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ================= New session ================= --}}
    @if ($showSessionSheet)
        <x-sheet title="New session" :badge="$campaign->name" close="$set('showSessionSheet', false)">
            <form wire:submit="createSession" class="space-y-4 p-4">
                <x-input-error :messages="$errors->get('session')" />

                <div>
                    <x-input-label for="session-title" value="Title" />
                    <input wire:model="sessionTitle" id="session-title" type="text" maxlength="100" autocomplete="off"
                        placeholder="e.g. Baseline, Week 6" class="{{ $field }}"
                        x-data x-init="$nextTick(() => $el.focus())">
                    <x-input-error :messages="$errors->get('sessionTitle')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="session-date" value="Date" />
                    <input wire:model="sessionDate" id="session-date" type="date" class="{{ $field }}">
                    <x-input-error :messages="$errors->get('sessionDate')" class="mt-1" />
                </div>

                @if ($teamSize > 0)
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-ink-400 bg-surface px-3 py-2 text-sm text-ink">
                        <input type="checkbox" wire:model="addEveryone" class="h-5 w-5 rounded border-ink-500 text-ink focus:ring-ink">
                        <span>Add all {{ $teamSize }} {{ Str::plural('athlete', $teamSize) }} on {{ $campaign->team->name }}</span>
                    </label>
                @else
                    <p class="text-xs text-ink-600">{{ $campaign->team->name }} has no athletes yet. You can add them to the session later.</p>
                @endif

                <p class="text-xs text-ink-700">
                    Using paper result sheets? After creating the session, go to <span class="font-semibold">Enter results</span> and make one sheet per paper,
                    with the athletes in the paper's order, so you can type each sheet in as it is written.
                </p>

                @unless ($campaign->battery_locked)
                    <p class="rounded-lg border-s-4 border-ink bg-ink-100 px-3 py-2 text-xs text-ink-800">
                        This is the first session: creating it locks the battery of {{ $campaign->tests->count() }} {{ Str::plural('test', $campaign->tests->count()) }} for good.
                    </p>
                @endunless

                <div class="flex justify-end gap-2 pt-1">
                    <x-secondary-button wire:click="$set('showSessionSheet', false)" type="button" class="min-h-11 sm:min-h-0">Cancel</x-secondary-button>
                    <x-primary-button wire:loading.attr="disabled" wire:target="createSession" class="min-h-11 sm:min-h-0">Create session</x-primary-button>
                </div>
            </form>
        </x-sheet>
    @endif
</div>
