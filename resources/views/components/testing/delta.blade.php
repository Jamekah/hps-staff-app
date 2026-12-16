@props([
    'delta' => null,
    'status',
    'baseline' => false,
    // 'percent' for Total % changes, 'points' for a test's points change.
    'unit' => 'percent',
])

{{--
    A progression change in neutral ink: the signed change and an arrow, or "Baseline".
    Testing has no module colour, so direction is told by the sign, the arrow and the words.
--}}
@php
    $text = match (true) {
        $baseline => 'Baseline',
        $delta === null => '—',
        default => ((float) $delta > 0 ? '+' : ((float) $delta < 0 ? '−' : '±'))
            .($unit === 'percent'
                ? number_format(abs((float) $delta), 1, '.', '').'%'
                : \App\Reports\ReportFormat::points(abs((float) $delta)).' pts'),
    };
    $arrow = match (true) {
        $baseline || $delta === null => '',
        $status === \App\Testing\Progression::PROGRESSION => '▲',
        $status === \App\Testing\Progression::REGRESSION => '▼',
        default => '',
    };
    $title = match (true) {
        $baseline => 'First result in this campaign',
        $delta === null => 'Not available',
        default => ucfirst($status),
    };
@endphp
<span {{ $attributes->class([
    'inline-flex items-center gap-1 whitespace-nowrap rounded-sm px-1.5 py-0.5 text-[11px] font-semibold tabular-nums',
    'border border-ink-400 text-ink-700' => $baseline,
    'bg-ink text-white' => ! $baseline && $status === \App\Testing\Progression::PROGRESSION,
    'border border-ink text-ink' => ! $baseline && $status === \App\Testing\Progression::REGRESSION,
    'text-ink-600' => ! $baseline && ! in_array($status, [\App\Testing\Progression::PROGRESSION, \App\Testing\Progression::REGRESSION], true),
]) }} title="{{ $title }}">@if ($arrow)<span aria-hidden="true">{{ $arrow }}</span>@endif{{ $text }}<span class="sr-only">, {{ $title }}</span></span>
