{{--
    Testing's tabs. Separate routes, so these are links. Testing has no module colour of its
    own (amber was the fifth and last hue): it uses neutral ink. Benchmarks shows for the owner
    alone (manage-benchmarks).

    The including page passes $current ('campaigns' | 'teams' | 'testers' | 'benchmarks'). It is not worked out
    from the route: Livewire re-renders on its own update route, where that would match nothing.
--}}
@php
    $tabs = [
        'campaigns' => ['route' => 'testing.campaigns', 'label' => 'Campaigns'],
        'teams' => ['route' => 'testing.teams', 'label' => 'Teams'],
    ];

    if (auth()->user()?->can('manage-testers')) {
        $tabs['testers'] = ['route' => 'testing.testers', 'label' => 'Testers'];
    }

    if (auth()->user()?->can('manage-benchmarks')) {
        $tabs['benchmarks'] = ['route' => 'testing.benchmarks', 'label' => 'Benchmarks'];
    }
@endphp

<nav class="hps-segment w-full sm:w-fit" aria-label="Testing sections">
    @foreach ($tabs as $key => $tab)
        @php($isCurrent = ($current ?? null) === $key)
        <a href="{{ route($tab['route']) }}" wire:navigate
            @if ($isCurrent) aria-current="page" @endif
            @class([
                'flex min-w-0 flex-1 items-center justify-center border-e border-ink-400 px-2 py-2 text-xs font-semibold uppercase tracking-label transition last:border-e-0 sm:flex-none sm:px-4',
                'min-h-11 sm:min-h-0',
                'bg-ink text-white' => $isCurrent,
                'bg-white text-ink-700 hover:bg-ink-100' => ! $isCurrent,
            ])>
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
