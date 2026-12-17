{{--
    Testing → one team. Athletes are listed by name and gender only: HPS stores no date of
    birth, contact details or photo, and never shows an age group (everyone is an adult).
--}}
@php($editable = ! $team->trashed())

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.teams') }}" wire:navigate
                class="inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">
                ← Teams
            </a>
            <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="truncate text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $team->name }}</h2>
                    <p class="text-sm text-ink-600">
                        {{ $team->sport }}
                        @unless ($editable)
                            <span class="ms-1 inline-block rounded-sm border border-ink-400 px-1.5 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-label text-ink-700">Archived</span>
                        @endunless
                    </p>
                </div>
                @if ($editable)
                    <div class="hidden gap-2 sm:flex">
                        <x-secondary-button wire:click="openAddSheet('existing')" type="button">Add existing athlete</x-secondary-button>
                        <x-primary-button wire:click="openAddSheet('new')" type="button">+ Add athletes</x-primary-button>
                    </div>
                @endif
            </div>
        </div>

        <x-flash />
        <x-input-error :messages="$errors->get('roster')" />

        @unless ($editable)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border-s-4 border-ink bg-ink-100 px-4 py-3 text-sm text-ink-800">
                <span>This team is archived. Its athletes and results are kept, but nothing can be changed until it is restored.</span>
                <x-secondary-button wire:click="restore" type="button">Restore team</x-secondary-button>
            </div>
        @endunless

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Athletes</h3>
                <span class="hps-label">{{ $roster->count() }}</span>
            </div>

            @forelse ($roster as $athlete)
                <div wire:key="athlete-{{ $athlete->id }}" class="hps-row flex items-center justify-between gap-3 px-3.5 py-2 first:border-t-0">
                    <span class="min-w-0 py-1.5">
                        <span class="block truncate text-[13px] font-semibold text-ink">{{ $athlete->full_name }}</span>
                        <span class="block text-xs text-ink-600">{{ ucfirst($athlete->gender->value) }}</span>
                    </span>
                    @if ($editable)
                        <span class="flex shrink-0 gap-1">
                            <button type="button" wire:click="openEditAthlete({{ $athlete->id }})"
                                class="inline-flex min-h-11 items-center px-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0 sm:py-2">
                                Edit
                            </button>
                            <button type="button" wire:click="removeAthlete({{ $athlete->id }})"
                                wire:confirm="Remove {{ $athlete->full_name }} from {{ $team->name }}? Their results are kept, and they can be added back."
                                class="inline-flex min-h-11 items-center px-2 text-[11px] font-semibold uppercase tracking-label text-accent-700 transition hover:text-accent sm:min-h-0 sm:py-2">
                                Remove
                            </button>
                        </span>
                    @endif
                </div>
            @empty
                <p class="p-6 text-center text-sm text-ink-600">
                    No athletes on this team yet.
                    @if ($editable)
                        Add them one after another — the form stays open.
                    @endif
                </p>
            @endforelse
        </div>

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Campaigns</h3>
                @if ($editable)
                    <a href="{{ route('testing.campaigns.create', ['team' => $team->id]) }}" wire:navigate
                        class="inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0">
                        + New campaign
                    </a>
                @else
                    <span class="hps-label">{{ $campaigns->count() }}</span>
                @endif
            </div>

            @forelse ($campaigns as $campaign)
                <a wire:key="campaign-{{ $campaign->id }}" href="{{ route('testing.campaigns.show', $campaign) }}" wire:navigate
                    class="hps-row flex min-h-11 items-center justify-between gap-3 p-3.5 transition first:border-t-0 hover:bg-ink-100">
                    <span class="min-w-0">
                        <span class="block truncate text-[13px] font-semibold text-ink">{{ $campaign->name }}</span>
                        <span class="block truncate text-xs text-ink-600">
                            {{ $campaign->tests_count }} {{ Str::plural('test', $campaign->tests_count) }} · {{ $campaign->sessions_count }} {{ Str::plural('session', $campaign->sessions_count) }}
                        </span>
                    </span>
                    @unless ($campaign->isActive())
                        <span class="shrink-0 rounded-sm border border-ink-400 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-label text-ink-700">Closed</span>
                    @endunless
                </a>
            @empty
                <p class="p-6 text-center text-sm text-ink-600">No campaigns for this team yet.</p>
            @endforelse
        </div>

        @if ($editable)
            <div class="space-y-2 sm:hidden">
                <x-primary-button wire:click="openAddSheet('new')" type="button" class="w-full justify-start py-4">+ Add athletes</x-primary-button>
                <x-secondary-button wire:click="openAddSheet('existing')" type="button" class="w-full justify-start py-4">Add existing athlete</x-secondary-button>
            </div>

            <div class="pt-2 text-end">
                <button type="button" wire:click="archive"
                    wire:confirm="Archive {{ $team->name }}? Its athletes and results are kept, and you can restore it later."
                    class="inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-accent sm:min-h-0">
                    Archive team
                </button>
            </div>
        @endif
    </div>

    {{-- ================= Add athletes ================= --}}
    @if ($showAddSheet)
        <x-sheet title="Add athletes" :badge="$team->name" badgeClass="bg-ink text-white" close="closeAddSheet">
            <div class="space-y-4 p-4">
                <div class="hps-segment">
                    @foreach (['new' => 'New athlete', 'existing' => 'Existing athlete'] as $mode => $label)
                        <button type="button" wire:click="setAddMode('{{ $mode }}')" aria-pressed="{{ $addMode === $mode ? 'true' : 'false' }}"
                            @class([
                                'flex-1 border-e border-ink-400 px-3 py-2 text-xs font-semibold uppercase tracking-label transition last:border-e-0',
                                'bg-ink text-white' => $addMode === $mode,
                                'bg-white text-ink-700 hover:bg-ink-100' => $addMode !== $mode,
                            ])>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                @if ($addedNames)
                    <div class="rounded-lg border-s-4 border-studio2 bg-studio2-tint px-3 py-2 text-xs text-studio2-dark" role="status">
                        <span class="font-semibold">Added {{ count($addedNames) }}:</span> {{ implode(', ', $addedNames) }}
                    </div>
                @endif

                <x-input-error :messages="$errors->get('roster')" />

                @if ($addMode === 'new')
                    <form wire:submit="addNew" class="space-y-4"
                        x-data x-init="$nextTick(() => $refs.name?.focus())"
                        x-on:athlete-added.window="$nextTick(() => $refs.name?.focus())">
                        <div>
                            <x-input-label for="new-name" value="Full name" />
                            <x-text-input wire:model="newName" id="new-name" x-ref="name" type="text" class="mt-1"
                                maxlength="{{ \App\Actions\Athletes\SaveAthlete::NAME_MAX }}" autocomplete="off" autocapitalize="words" autofocus />
                            <x-input-error :messages="$errors->get('full_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label value="Gender" />
                            <div class="hps-segment mt-1" role="group" aria-label="Gender">
                                @foreach ($genders as $gender)
                                    <button type="button" wire:click="$set('newGender', '{{ $gender->value }}')"
                                        aria-pressed="{{ $newGender === $gender->value ? 'true' : 'false' }}"
                                        @class([
                                            'flex-1 border-e border-ink-400 px-3 py-2 text-sm font-semibold transition last:border-e-0',
                                            'bg-ink text-white' => $newGender === $gender->value,
                                            'bg-white text-ink-700 hover:bg-ink-100' => $newGender !== $gender->value,
                                        ])>
                                        {{ ucfirst($gender->value) }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-ink-600">Grading uses separate benchmarks for men and women.</p>
                            <x-input-error :messages="$errors->get('gender')" class="mt-1" />
                        </div>

                        <div>
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-ink-400 bg-surface px-3 py-2 text-sm text-ink-800">
                                <input type="checkbox" wire:model="newAdultConfirmed" class="h-5 w-5 border-ink-400 text-ink focus:ring-ink">
                                <span class="font-semibold">This athlete is 18 or over</span>
                            </label>
                            <p class="mt-1 text-xs text-ink-600">HPS tests adults only and grades on the adult tables.</p>
                            <x-input-error :messages="$errors->get('adult_confirmed')" class="mt-1" />
                        </div>

                        @if ($duplicates->isNotEmpty())
                            <div class="space-y-2 rounded-lg border-s-4 border-ink bg-ink-100 px-3 py-3 text-sm text-ink-800" role="alert">
                                <p class="font-semibold">
                                    {{ $duplicates->count() === 1 ? 'An athlete' : $duplicates->count().' athletes' }}
                                    called {{ $duplicates->first()->full_name }} ({{ ucfirst($newGender) }}) already
                                    {{ $duplicates->count() === 1 ? 'exists' : 'exist' }}. Is this the same person?
                                </p>
                                @foreach ($duplicates as $match)
                                    <div wire:key="dup-{{ $match->id }}" class="flex items-center justify-between gap-3 rounded-lg border border-ink-400 bg-white px-3 py-2">
                                        <span class="min-w-0 text-xs text-ink-700">
                                            <span class="block font-semibold text-ink">{{ $match->full_name }}</span>
                                            {{ $match->teams->isNotEmpty() ? 'On '.$match->teams->pluck('name')->join(', ') : 'Not on any team' }}
                                        </span>
                                        @if ($match->teams->contains('id', $team->id))
                                            <span class="shrink-0 text-[11px] font-semibold uppercase tracking-label text-ink-700">Already on this team</span>
                                        @else
                                            <button type="button" wire:click="addExisting({{ $match->id }})"
                                                class="inline-flex min-h-11 shrink-0 items-center rounded-lg border border-ink px-3 text-[11px] font-semibold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white sm:min-h-0 sm:py-2">
                                                Same person — add them
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                                <button type="button" wire:click="addNewAnyway"
                                    class="inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 underline transition hover:text-ink sm:min-h-0">
                                    No, a different person — add as new
                                </button>
                            </div>
                        @endif

                        <div class="flex justify-end gap-2 pt-1">
                            <x-secondary-button wire:click="closeAddSheet" type="button">Done</x-secondary-button>
                            <x-primary-button wire:loading.attr="disabled">Add to team</x-primary-button>
                        </div>
                    </form>
                @else
                    <div class="space-y-3">
                        <input type="search" wire:model.live.debounce.300ms="existingSearch" placeholder="Search athletes by name…"
                            aria-label="Search athletes"
                            class="min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink placeholder:text-ink-500 focus:border-ink focus:ring-0">

                        <div class="max-h-72 overflow-y-auto rounded-lg border border-ink-400 bg-surface">
                            @forelse ($existing as $athlete)
                                <div wire:key="existing-{{ $athlete->id }}" class="flex items-center justify-between gap-2 border-b border-ink-200 px-3 py-2 last:border-b-0">
                                    <span class="min-w-0 text-xs text-ink-600">
                                        <span class="block truncate text-sm font-semibold text-ink">{{ $athlete->full_name }}</span>
                                        {{ ucfirst($athlete->gender->value) }}{{ $athlete->teams->isNotEmpty() ? ' · '.$athlete->teams->pluck('name')->join(', ') : '' }}
                                    </span>
                                    <button type="button" wire:click="addExisting({{ $athlete->id }})"
                                        class="inline-flex min-h-11 shrink-0 items-center rounded-lg border border-ink px-3 text-[11px] font-semibold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white sm:min-h-0 sm:py-2">
                                        Add
                                    </button>
                                </div>
                            @empty
                                <p class="p-3 text-xs text-ink-600">
                                    {{ trim($existingSearch) !== '' ? 'No athletes match that search.' : 'Every athlete is already on this team.' }}
                                </p>
                            @endforelse
                        </div>
                        @if ($existing->count() >= \App\Livewire\Testing\TeamPage::EXISTING_RESULTS)
                            <p class="text-xs text-ink-600">Showing the first {{ \App\Livewire\Testing\TeamPage::EXISTING_RESULTS }}. Type a name to narrow it down.</p>
                        @endif

                        <div class="flex justify-end">
                            <x-secondary-button wire:click="closeAddSheet" type="button">Done</x-secondary-button>
                        </div>
                    </div>
                @endif
            </div>
        </x-sheet>
    @endif

    {{-- ================= Edit athlete ================= --}}
    @if ($editingAthleteId)
        <x-sheet title="Edit athlete" close="$set('editingAthleteId', null)">
            <form wire:submit="saveAthlete" class="space-y-4 p-4">
                <div>
                    <x-input-label for="edit-name" value="Full name" />
                    <x-text-input wire:model="editName" id="edit-name" type="text" class="mt-1"
                        maxlength="{{ \App\Actions\Athletes\SaveAthlete::NAME_MAX }}" autocomplete="off" />
                    <x-input-error :messages="$errors->get('editFullName')" class="mt-1" />
                </div>

                <div>
                    <x-input-label value="Gender" />
                    <div class="hps-segment mt-1" role="group" aria-label="Gender">
                        @foreach ($genders as $gender)
                            <button type="button" wire:click="$set('editGender', '{{ $gender->value }}')"
                                aria-pressed="{{ $editGender === $gender->value ? 'true' : 'false' }}"
                                @class([
                                    'flex-1 border-e border-ink-400 px-3 py-2 text-sm font-semibold transition last:border-e-0',
                                    'bg-ink text-white' => $editGender === $gender->value,
                                    'bg-white text-ink-700 hover:bg-ink-100' => $editGender !== $gender->value,
                                ])>
                                {{ ucfirst($gender->value) }}
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-ink-600">Results already recorded keep the gender they were graded with.</p>
                    <x-input-error :messages="$errors->get('editGender')" class="mt-1" />
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <x-secondary-button wire:click="$set('editingAthleteId', null)" type="button">Cancel</x-secondary-button>
                    <x-primary-button>Save changes</x-primary-button>
                </div>
            </form>
        </x-sheet>
    @endif
</div>
