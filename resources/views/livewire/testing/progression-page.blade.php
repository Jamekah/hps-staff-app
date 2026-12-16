{{--
    A campaign's progression over its finalised sessions: athletes down the side, sessions across,
    each cell Total % and the change since that athlete's previous result. Phones scroll the table
    sideways inside its panel; the athlete column stays put.
--}}
@php
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.campaigns.show', $campaign) }}" wire:navigate class="{{ $link }}">← {{ $campaign->name }}</a>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-ink sm:text-2xl">Progression</h2>
            <p class="text-sm text-ink-600">{{ $campaign->team->name }} · finalised sessions only</p>
        </div>

        @if ($sessions->isEmpty() || $athletes->isEmpty())
            <div class="hps-panel p-6 text-center text-sm text-ink-600">
                No finalised results yet. Progression appears once a session with results is finalised.
            </div>
        @else
            @if ($openSessions > 0)
                <p class="text-xs text-ink-600">
                    {{ $openSessions }} {{ Str::plural('session', $openSessions) }} still in progress {{ $openSessions === 1 ? 'is' : 'are' }} not included until finalised.
                </p>
            @endif

            <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,8fr)_minmax(0,4fr)]">
                <div class="hps-panel">
                    <div class="hps-panel-head">
                        <h3 class="text-sm font-bold tracking-tight text-ink">Total % by session</h3>
                        <span class="hps-label">{{ $athletes->count() }} {{ Str::plural('athlete', $athletes->count()) }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-ink-200">
                                    <th class="sticky left-0 z-10 bg-white px-3.5 py-2 text-start"><span class="hps-label">Athlete</span></th>
                                    @foreach ($sessions as $session)
                                        <th class="px-3 py-2 text-start align-bottom">
                                            <a href="{{ route('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id]) }}" wire:navigate class="block hover:underline">
                                                <span class="block text-[11px] font-semibold uppercase tracking-label text-ink">S{{ $numbers[$session->id] ?? '?' }}</span>
                                                <span class="block whitespace-nowrap text-xs font-normal text-ink-600">{{ $session->session_date->format('j M y') }}</span>
                                            </a>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($athletes as $athlete)
                                    <tr wire:key="athlete-{{ $athlete->id }}" class="border-t border-ink-200 first:border-t-0">
                                        <td class="sticky left-0 z-10 bg-white px-3.5 py-2">
                                            <a href="{{ route('testing.campaigns.progression.athlete', ['campaign' => $campaign->id, 'athlete' => $athlete->id]) }}" wire:navigate
                                                class="inline-flex min-h-11 items-center font-semibold text-ink underline-offset-2 hover:underline sm:min-h-0">{{ $athlete->full_name }}</a>
                                            @if ($athlete->trashed())
                                                <span class="ms-1 text-[10px] font-semibold uppercase tracking-label text-ink-500">Archived</span>
                                            @endif
                                        </td>
                                        @foreach ($sessions as $session)
                                            @php($entry = $cells[$athlete->id][$session->id] ?? null)
                                            <td class="whitespace-nowrap px-3 py-2 align-top">
                                                @if ($entry === null)
                                                    <span class="text-ink-400" title="No result in this session">—</span>
                                                @elseif ($entry['percent'] === null)
                                                    <span class="text-xs text-ink-600">ungraded</span>
                                                @else
                                                    <span class="block font-semibold tabular-nums text-ink">{{ \App\Reports\ReportFormat::percent($entry['percent']) }}</span>
                                                    <span class="block text-xs text-ink-600">{{ $entry['overall_grade'] }}</span>
                                                    <x-testing.delta class="mt-0.5" :delta="$entry['overall_delta']" :status="$entry['status']" :baseline="$entry['baseline']" />
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @if ($distributionChart)
                    <div class="hps-panel">
                        <div class="hps-panel-head">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Latest session: overall grades</h3>
                            <span class="hps-label">S{{ $numbers[$latestSession->id] ?? '?' }}</span>
                        </div>
                        <div class="p-3.5">
                            <x-testing.chart :svg="$distributionChart">{{ $latestSession->title }} · {{ $latestSession->session_date->format('j M Y') }}</x-testing.chart>
                        </div>
                    </div>
                @endif
            </div>

            <p class="text-xs text-ink-600">
                S numbers are this campaign's finalised sessions in order. Each change compares with the athlete's previous result in this campaign;
                the first is their baseline. Tap an athlete for their results test by test and their report.
            </p>
        @endif
    </div>
</div>
