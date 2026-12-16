{{--
    One athlete across a campaign's finalised sessions: Total % trend, recent scores by test, the
    session list with changes, and each test session by session. Grade colours appear only on
    grades (in the charts, always with the grade name in the legend or tooltip).
--}}
@use('App\Reports\ReportFormat')
@use('App\Testing\Progression')
@php
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $sides = ['N' => '', 'L' => 'Left', 'R' => 'Right'];
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.campaigns.progression', $campaign) }}" wire:navigate class="{{ $link }}">← Progression</a>
            <div class="mt-1 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $athlete->full_name }}</h2>
                    <p class="text-sm text-ink-600">
                        {{ $campaign->name }} · {{ $campaign->team->name }} · {{ count($timeline) }} finalised {{ Str::plural('session', count($timeline)) }}
                        @if ($athlete->trashed())
                            <span class="ms-1 inline-block rounded-sm border border-ink-400 px-1.5 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-label text-ink-700">Archived</span>
                        @endif
                    </p>
                </div>
                <a href="{{ route('testing.campaigns.progression.athlete.report', ['campaign' => $campaign->id, 'athlete' => $athlete->id]) }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-ink px-4 text-xs font-semibold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white sm:min-h-0 sm:py-2">Download PDF</a>
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Total % by session</h3>
                </div>
                <div class="p-3.5">
                    <x-testing.chart :svg="$trendChart">Each point is coloured by its overall grade, named in the legend.</x-testing.chart>
                </div>
            </div>
            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Score by test</h3>
                    <span class="hps-label">Last {{ count($comparedSeries) }}</span>
                </div>
                <div class="p-3.5">
                    <x-testing.chart :svg="$testsChart" :series="$comparedSeries">Each bar is the share of that test's maximum score. Tap a session to hide or show it.</x-testing.chart>
                </div>
            </div>
        </div>

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Sessions</h3>
            </div>
            @foreach ($timeline as $entry)
                <div wire:key="entry-{{ $entry['session_id'] }}" class="hps-row flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-3.5 py-2.5 first:border-t-0">
                    <div class="min-w-0">
                        <span class="block text-[13px] font-semibold text-ink">S{{ $numbers[$entry['session_id']] ?? '?' }} · {{ $entry['session']->title }}</span>
                        <span class="block text-xs text-ink-600">
                            {{ $entry['session']->session_date->format('j M Y') }} · {{ ReportFormat::points($entry['result']->acquired) }} / {{ $entry['result']->maximum }} pts
                            @if ($entry['prior_session_id'])
                                · vs {{ $sessionTitles[$entry['prior_session_id']] ?? 'previous' }}
                            @endif
                        </span>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        @if ($entry['percent'] === null)
                            <span class="text-xs text-ink-600">No test could be graded</span>
                        @else
                            <span class="font-semibold tabular-nums text-ink">{{ ReportFormat::percent($entry['percent']) }}</span>
                            <span class="text-ink-700">{{ $entry['overall_grade'] }}</span>
                        @endif
                        <x-testing.delta :delta="$entry['overall_delta']" :status="$entry['status']" :baseline="$entry['baseline']" />
                        @if ($entry['ideal'])
                            <span class="rounded-sm border border-ink-400 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-label text-ink-700" title="Good or better on every test, overall Good or better, and improving (or a baseline)">★ Ideal</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">By test</h3>
            </div>
            @foreach ($campaign->tests as $test)
                @php($rows = collect($timeline)->filter(fn (array $entry) => isset($entry['tests'][$test->id])))
                @continue($rows->isEmpty())
                <div wire:key="test-{{ $test->id }}" class="hps-row px-3.5 py-3 first:border-t-0">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <h4 class="text-[13px] font-bold text-ink">{{ $test->name }}</h4>
                        <span class="text-xs text-ink-600">{{ $test->unit }} · {{ $test->direction->label() }}</span>
                    </div>
                    <ul class="mt-1.5 space-y-1.5">
                        @foreach ($rows as $entry)
                            @php($row = $entry['tests'][$test->id])
                            <li class="flex flex-wrap items-start justify-between gap-x-3 gap-y-0.5 text-sm">
                                <span class="w-10 shrink-0 text-xs font-semibold text-ink-600">S{{ $numbers[$entry['session_id']] ?? '?' }}</span>
                                <span class="min-w-0 flex-1">
                                    @foreach ($row['sides'] as $side)
                                        <span class="block">
                                            @if ($sides[$side['side']] ?? '')<span class="text-xs text-ink-600">{{ $sides[$side['side']] }}:</span>@endif
                                            @if ($side['result'] === null)
                                                <span class="text-ink-600">not done</span>
                                            @else
                                                <span class="font-semibold tabular-nums text-ink">{{ \App\Charts\TestingCharts::number((string) $side['result']) }} {{ $test->unit }}</span>
                                                @if ($side['grade'])<span class="text-ink-700">· {{ $side['grade'] }}</span>@endif
                                                @if ($side['indicator'])
                                                    <span class="text-xs text-ink-600">· {{ ((float) $side['change'] > 0 ? '+' : '').\App\Charts\TestingCharts::number((string) $side['change']) }} {{ $test->unit }},
                                                        <span @class(['font-semibold text-ink' => $side['indicator'] !== Progression::SAME])>{{ $side['indicator'] }}</span></span>
                                                @endif
                                            @endif
                                        </span>
                                    @endforeach
                                    @if ($row['flag'] === 'no_benchmark')
                                        <span class="block text-xs italic text-ink-600">Ungraded: no benchmark</span>
                                    @endif
                                </span>
                                <span class="shrink-0 text-end">
                                    @if ($row['performed'])
                                        <span class="text-xs tabular-nums text-ink-700">{{ ReportFormat::points($row['contribution']) }} / {{ $row['score_max'] }} pts</span>
                                        <x-testing.delta class="ms-1" unit="points" :delta="$row['score_delta']" :status="$row['status']" :baseline="$row['score_delta'] === null" />
                                    @else
                                        <span class="text-xs text-ink-600">not scored</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        <p class="text-xs text-ink-600">
            Each change compares with this athlete's most recent earlier result in this campaign. Points changes already allow for direction;
            raw changes say improved or declined by the test's direction, so a faster sprint is an improvement even though the time went down.
        </p>
    </div>
</div>
