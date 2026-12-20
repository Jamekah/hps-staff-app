{{--
    Result entry's two layouts: by paper sheet (athletes across, tests down, as written on the
    day) and by test (one station, everyone). $current: 'sheet' | 'test'.
--}}
@php
    $params = ['campaign' => $campaign->id, 'session' => $session->id];
    $tabs = [
        'sheet' => ['url' => route('testing.sessions.sheets', $params), 'label' => 'By sheet'],
        'test' => ['url' => route('testing.sessions.results', $params), 'label' => 'By test'],
    ];
@endphp

<nav class="hps-segment w-full sm:w-fit" aria-label="Result entry layout">
    @foreach ($tabs as $key => $tab)
        @php($isCurrent = $current === $key)
        <a href="{{ $tab['url'] }}" wire:navigate
            @if ($isCurrent) aria-current="page" @endif
            @class([
                'flex min-h-11 flex-1 items-center justify-center border-e border-ink-400 px-4 py-2 text-xs font-semibold uppercase tracking-label transition last:border-e-0 sm:min-h-0 sm:flex-none',
                'bg-ink text-white' => $isCurrent,
                'bg-white text-ink-700 hover:bg-ink-100' => ! $isCurrent,
            ])>{{ $tab['label'] }}</a>
    @endforeach
</nav>
