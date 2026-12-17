{{--
    Testing → Teams. Neutral ink throughout: Testing has no module colour, and grade colours
    appear only on grades (not on this page at all).
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div class="flex items-center justify-between gap-3">
            <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>
            <x-primary-button wire:click="openCreate" type="button" class="hidden sm:inline-flex">
                + New team
            </x-primary-button>
        </div>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'teams'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Teams</h3>
                <span class="hps-label">{{ $teams->count() }}</span>
            </div>

            <div class="border-b border-ink-200 p-3 sm:p-4">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search teams or sports…"
                    aria-label="Search teams"
                    class="min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0 sm:min-h-0 sm:w-80">
            </div>

            @forelse ($teams as $team)
                <div wire:key="team-{{ $team->id }}" class="hps-row flex items-center gap-3 first:border-t-0">
                    <a href="{{ route('testing.teams.show', $team) }}" wire:navigate
                        class="flex min-h-11 min-w-0 flex-1 items-center justify-between gap-3 p-3.5 transition hover:bg-ink-100">
                        <span class="min-w-0">
                            <span class="block truncate text-[13px] font-semibold text-ink">{{ $team->name }}</span>
                            <span class="block truncate text-xs text-ink-600">{{ $team->sport }}</span>
                        </span>
                        <span class="shrink-0 text-end text-xs font-semibold text-ink-700">
                            {{ $team->active_athletes_count }} {{ Str::plural('athlete', $team->active_athletes_count) }}
                        </span>
                    </a>
                    <button type="button" wire:click="openEdit({{ $team->id }})"
                        class="me-2 inline-flex min-h-11 shrink-0 items-center px-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">
                        Edit
                    </button>
                </div>
            @empty
                <p class="p-6 text-center text-sm text-ink-600">
                    @if (trim($search) !== '')
                        No teams match that search.
                    @else
                        No teams yet. Create one to start adding athletes.
                    @endif
                </p>
            @endforelse
        </div>

        @if ($archivedCount > 0)
            <div class="hps-panel">
                <button type="button" wire:click="$toggle('showArchived')"
                    class="hps-panel-head w-full min-h-11 text-start transition hover:bg-ink-100" aria-expanded="{{ $showArchived ? 'true' : 'false' }}">
                    <span class="text-sm font-bold tracking-tight text-ink">Archived teams</span>
                    <span class="hps-label">{{ $showArchived ? 'Hide' : 'Show' }} · {{ $archivedCount }}</span>
                </button>

                @if ($showArchived)
                    @forelse ($archivedTeams as $team)
                        <div wire:key="archived-{{ $team->id }}" class="hps-row flex items-center gap-3 first:border-t-0">
                            <a href="{{ route('testing.teams.show', $team) }}" wire:navigate
                                class="flex min-h-11 min-w-0 flex-1 items-center gap-3 p-3.5 transition hover:bg-ink-100">
                                <span class="min-w-0">
                                    <span class="block truncate text-[13px] font-semibold text-ink-700">{{ $team->name }}</span>
                                    <span class="block truncate text-xs text-ink-600">{{ $team->sport }} · archived {{ $team->deleted_at->format('j M Y') }}</span>
                                </span>
                            </a>
                            <button type="button" wire:click="restore({{ $team->id }})"
                                class="me-2 inline-flex min-h-11 shrink-0 items-center px-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">
                                Restore
                            </button>
                        </div>
                    @empty
                        <p class="p-6 text-center text-sm text-ink-600">No archived teams match that search.</p>
                    @endforelse
                @endif
            </div>
        @endif

        <x-primary-button wire:click="openCreate" type="button" class="w-full justify-start py-4 sm:hidden">
            + New team
        </x-primary-button>
    </div>

    @if ($showTeamForm)
        <x-sheet :title="$editingTeamId ? 'Edit team' : 'New team'" close="$set('showTeamForm', false)">
            <form wire:submit="saveTeam" class="space-y-4 p-4">
                <div>
                    <x-input-label for="team-name" value="Team name" />
                    <x-text-input wire:model="name" id="team-name" type="text" class="mt-1" maxlength="100"
                        placeholder="PNG Hunters U20, Women's 7s…" autofocus />
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>

                <div>
                    <x-input-label for="team-sport" value="Sport" />
                    <select wire:model.live="sport" id="team-sport"
                        class="mt-1 block min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-1.5 text-sm text-ink focus:border-ink focus:ring-0 sm:min-h-0">
                        <option value="">Choose…</option>
                        @foreach ($sports as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                        <option value="{{ \App\Support\Sports::OTHER }}">Other…</option>
                    </select>
                    <x-input-error :messages="$errors->get('sport')" class="mt-1" />
                </div>

                @if ($sport === \App\Support\Sports::OTHER)
                    <div>
                        <x-input-label for="team-custom-sport" value="Which sport?" />
                        <x-text-input wire:model="customSport" id="team-custom-sport" type="text" class="mt-1" maxlength="100" />
                        <x-input-error :messages="$errors->get('customSport')" class="mt-1" />
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-1">
                    <x-secondary-button wire:click="$set('showTeamForm', false)" type="button">Cancel</x-secondary-button>
                    <x-primary-button>{{ $editingTeamId ? 'Save changes' : 'Create team' }}</x-primary-button>
                </div>
            </form>
        </x-sheet>
    @endif
</div>
