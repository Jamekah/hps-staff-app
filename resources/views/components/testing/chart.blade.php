@props([
    'svg',
    'series' => [],
    // true: show the SVG at its own size and scroll sideways when wider than the space (wide graphs on phones).
    'natural' => false,
])

{{--
    A server-rendered SVG chart (App\Charts). Complete without JavaScript; Alpine only adds a
    line naming the mark you tapped or hovered, and session toggles for multi-session charts.
    Hover dimming and series hiding are page CSS in app.css — nothing is styled inside the SVG.
--}}
<figure {{ $attributes->class('flex w-full max-w-xl flex-col gap-2') }}
    data-chart
    x-data="{ value: null, hidden: [] }"
    x-bind:data-chart-hidden="hidden.join(' ')"
    x-on:mouseover="const mark = $event.target.closest('[data-mark]'); if (mark) value = mark.dataset.value"
    x-on:click="const mark = $event.target.closest('[data-mark]'); if (mark) value = mark.dataset.value">
    @if ($series !== [])
        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Show or hide sessions" x-cloak x-show="true">
            @foreach ($series as $index => $name)
                <button type="button"
                    class="min-h-11 rounded-lg border border-ink-400 px-3 text-xs font-semibold text-ink-800 sm:min-h-0 sm:py-1"
                    x-on:click.stop="hidden = hidden.includes('s{{ $index }}') ? hidden.filter(key => key !== 's{{ $index }}') : [...hidden, 's{{ $index }}']"
                    x-bind:aria-pressed="hidden.includes('s{{ $index }}') ? 'false' : 'true'"
                    x-bind:class="hidden.includes('s{{ $index }}') && 'line-through opacity-50'">{{ $name }}</button>
            @endforeach
        </div>
    @endif

    <div @class([
        'rounded-lg border border-ink-200',
        'overflow-x-auto [&>svg]:mx-auto [&>svg]:block [&>svg]:max-w-none' => $natural,
        'overflow-hidden [&>svg]:block [&>svg]:h-auto [&>svg]:w-full' => ! $natural,
    ])>{!! $svg !!}</div>

    <p class="min-h-4 text-xs font-semibold text-ink-800" aria-live="polite" x-cloak x-show="value" x-text="value"></p>

    @if (! $slot->isEmpty())
        <figcaption class="text-xs text-ink-600">{{ $slot }}</figcaption>
    @endif
</figure>
