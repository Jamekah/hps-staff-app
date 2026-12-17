{{--
    Benchmarks' own sections (the owner only), under Testing's tabs. $current: 'benchmarks' |
    'tests' | 'scales' | 'history'.
--}}
@php
    $sections = [
        'benchmarks' => ['route' => 'testing.benchmarks', 'label' => 'Benchmarks'],
        'tests' => ['route' => 'testing.benchmarks.tests', 'label' => 'Tests'],
        'scales' => ['route' => 'testing.benchmarks.scales', 'label' => 'Scales'],
        'history' => ['route' => 'testing.benchmarks.history', 'label' => 'History'],
    ];
@endphp

{{-- The row's rule is an inset shadow, not a border: a -1px margin on the links would give this
     horizontally scrolling row a vertical scrollbar. --}}
<nav class="flex gap-4 overflow-x-auto overflow-y-hidden shadow-[inset_0_-1px_0_theme(colors.ink.200)]" aria-label="Benchmark sections">
    @foreach ($sections as $key => $section)
        @php($isCurrent = ($current ?? null) === $key)
        <a href="{{ route($section['route']) }}" wire:navigate
            @if ($isCurrent) aria-current="page" @endif
            @class([
                'inline-flex min-h-11 shrink-0 items-center border-b-2 px-1 text-xs font-semibold uppercase tracking-label transition',
                'border-ink text-ink' => $isCurrent,
                'border-transparent text-ink-600 hover:text-ink' => ! $isCurrent,
            ])>{{ $section['label'] }}</a>
    @endforeach
</nav>
