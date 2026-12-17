{{--
    Testing → Testers. Admins switch can_test here — and only can_test: this is the narrow
    exception to "an admin never edits someone who has a login" (UserPolicy::setTester).
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'testers'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Testers</h3>
                <span class="hps-label">{{ $testerCount }} with access</span>
            </div>

            <div class="space-y-2 border-b border-ink-200 p-3 sm:p-4">
                <p class="text-xs text-ink-600">
                    Testers can open Testing, manage teams and athletes, and record results. Admins always can.
                    Only staff who can sign in are listed.
                </p>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search staff…"
                    aria-label="Search staff"
                    class="min-h-11 w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink placeholder:text-ink-500 focus:border-ink focus:ring-0 sm:min-h-0 sm:w-80">
            </div>

            @forelse ($people as $person)
                <div wire:key="tester-{{ $person->id }}" class="hps-row flex min-h-11 items-center justify-between gap-3 px-3.5 py-2 first:border-t-0">
                    <span class="min-w-0 py-1">
                        <span class="block truncate text-[13px] font-semibold text-ink">{{ $person->name }}</span>
                        <span class="block truncate text-xs text-ink-600">{{ $person->position ?: $person->role->label() }}</span>
                    </span>

                    @if ($person->isAdmin())
                        <span class="shrink-0 rounded-sm border border-ink-400 px-2 py-1 text-[10px] font-semibold uppercase tracking-label text-ink-700">Always on</span>
                    @else
                        <button type="button" role="switch" aria-checked="{{ $person->can_test ? 'true' : 'false' }}"
                            aria-label="{{ $person->name }} can use Testing"
                            wire:click="setTester({{ $person->id }}, {{ $person->can_test ? 'false' : 'true' }})"
                            class="flex min-h-11 shrink-0 items-center gap-2 text-[11px] font-semibold uppercase tracking-label text-ink-700 sm:min-h-0">
                            <span class="hidden sm:inline">{{ $person->can_test ? 'On' : 'Off' }}</span>
                            <span @class([
                                'relative inline-flex h-6 w-11 items-center rounded-full border transition',
                                'border-ink bg-ink' => $person->can_test,
                                'border-ink-400 bg-ink-200' => ! $person->can_test,
                            ])>
                                <span @class([
                                    'inline-block h-4 w-4 rounded-full bg-white shadow transition',
                                    'translate-x-6' => $person->can_test,
                                    'translate-x-1' => ! $person->can_test,
                                ])></span>
                            </span>
                        </button>
                    @endif
                </div>
            @empty
                <p class="p-6 text-center text-sm text-ink-600">No staff match that search.</p>
            @endforelse
        </div>
    </div>
</div>
