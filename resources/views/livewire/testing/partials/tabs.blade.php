{{--
    Testing's tabs. Separate routes, so these are links. Testing has no module colour of its
    own (amber was the fifth and last hue): it uses neutral ink. Campaigns arrives in step 3,
    Benchmarks (owner only) in step 5 — neither is shown until it exists.
--}}
@php
    $tabs = [['route' => 'testing.teams', 'match' => 'testing.teams*', 'label' => 'Teams']];

    if (auth()->user()?->can('manage-testers')) {
        $tabs[] = ['route' => 'testing.testers', 'match' => 'testing.testers', 'label' => 'Testers'];
    }
@endphp

<nav class="hps-segment w-full sm:w-fit" aria-label="Testing sections">
    @foreach ($tabs as $tab)
        @php($current = request()->routeIs($tab['match']))
        <a href="{{ route($tab['route']) }}" wire:navigate
            @if ($current) aria-current="page" @endif
            @class([
                'flex flex-1 items-center justify-center border-e border-ink-400 px-4 py-2 text-xs font-semibold uppercase tracking-label transition last:border-e-0 sm:flex-none',
                'min-h-11 sm:min-h-0',
                'bg-ink text-white' => $current,
                'bg-white text-ink-700 hover:bg-ink-100' => ! $current,
            ])>
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
