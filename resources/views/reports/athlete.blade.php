@extends('reports.layout')
@use('App\Reports\ReportFormat')

@section('title', __('Athlete report'))

@section('content')
    <h1>{{ $athlete->full_name }}</h1>
    <table class="meta">
        <tr><td class="label">{{ __('Campaign') }}</td><td>{{ $campaign->name }}</td></tr>
        <tr><td class="label">{{ __('Team') }}</td><td>{{ $campaign->team->name }} · {{ $campaign->team->sport }}</td></tr>
        <tr><td class="label">{{ __('Battery') }}</td><td>{{ $campaign->tests->pluck('name')->join(', ') }}</td></tr>
        <tr><td class="label">{{ __('Sessions') }}</td><td>{{ trans_choice(':count finalised session with results|:count finalised sessions with results', count($timeline)) }}</td></tr>
    </table>

    <h2>{{ __('Total % by session') }}</h2>
    <div class="chart"><img src="{{ $trendChart }}" style="width:115mm;" alt="{{ __('Total % by session') }}"></div>

    <h2>{{ __('Score by test (most recent sessions, % of each test’s maximum)') }}</h2>
    <div class="chart"><img src="{{ $testsChart }}" style="width:115mm;" alt="{{ __('Score by test') }}"></div>

    <div class="block">
    <h2>{{ __('Sessions') }}</h2>
    <table>
        <thead>
            <tr>
                <th>{{ __('Session') }}</th>
                <th>{{ __('Graded as') }}</th>
                <th>{{ __('Acquired / max') }}</th>
                <th>{{ __('Total') }}</th>
                <th>{{ __('Overall grade') }}</th>
                <th>{{ __('Change') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($timeline as $entry)
                <tr>
                    <td>
                        <strong>S{{ $numbers[$entry['session_id']] ?? '?' }}</strong> · {{ $entry['session']->title }}
                        <div class="small muted">{{ $entry['session']->session_date->format('j M Y') }}</div>
                    </td>
                    <td class="small">{{ $entry['result']->gender }}</td>
                    <td>{{ ReportFormat::points($entry['result']->acquired) }} / {{ $entry['result']->maximum }}</td>
                    <td class="nowrap">{{ ReportFormat::percent($entry['percent']) ?? __('ungraded') }}</td>
                    <td class="nowrap">
                        @if ($entry['overall_grade'])<span class="swatch" style="background: {{ $gradeColours[$entry['overall_grade']] ?? $c['ink-400'] }};"></span>{{ $entry['overall_grade'] }}@else<span class="flag">{{ __('No test could be graded') }}</span>@endif
                        @if ($entry['ideal'])<div class="small">★ {{ __('Ideal athlete (derived)') }}</div>@endif
                    </td>
                    <td class="small">{{ ReportFormat::overallChange($entry['overall_delta'], $entry['status'], $entry['baseline']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    <h2>{{ __('By test') }}</h2>
    @foreach ($byTest as $section)
        @php($test = $section['test'])
        <div class="block">
            <h3>{{ $test->name }} <span class="small muted">· {{ $test->unit }} · {{ $test->direction->label() }}</span></h3>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Session') }}</th>
                        <th>{{ __('Side') }}</th>
                        <th>{{ __('Result') }}</th>
                        <th>{{ __('Grade') }}</th>
                        <th>{{ __('Score') }}</th>
                        <th>{{ __('Benchmark') }}</th>
                        <th>{{ __('Raw change') }}</th>
                        <th>{{ __('Points change') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($section['rows'] as $line)
                        @php($row = $line['row'])
                        @foreach ($row['sides'] as $side)
                            <tr>
                                @if ($loop->first)
                                    <td rowspan="{{ count($row['sides']) }}" class="nowrap">S{{ $numbers[$line['entry']['session_id']] ?? '?' }}</td>
                                @endif
                                <td>{{ $side['side'] === 'N' ? '—' : $side['side'] }}</td>
                                <td class="nowrap">{{ $side['result'] === null ? __('not done') : $side['result'].' '.$test->unit }}</td>
                                <td class="nowrap">@if ($side['grade'])<span class="swatch" style="background: {{ $gradeColours[$side['grade']] ?? $c['ink-400'] }};"></span>{{ $side['grade'] }}@else<span class="muted">—</span>@endif</td>
                                <td>{{ $side['grade'] ? $side['score'] : '—' }}</td>
                                @if ($loop->first)
                                    <td rowspan="{{ count($row['sides']) }}" class="small">
                                        {{ $line['benchmark'] ?? '—' }}
                                        @if ($line['flag'])<div class="flag">{{ $line['flag'] }}</div>@endif
                                    </td>
                                @endif
                                <td class="small">{{ ReportFormat::rawChange($test, $side['change'], $side['indicator']) ?? '—' }}</td>
                                @if ($loop->first)
                                    <td rowspan="{{ count($row['sides']) }}" class="small">
                                        @if ($row['performed']){{ ReportFormat::points($row['contribution']) }} / {{ $row['score_max'] }} · {{ ReportFormat::scoreChange($row['score_delta'], $row['status']) }}@else{{ __('not scored') }}@endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    <p class="small muted">{{ __('S numbers are this campaign’s finalised sessions in order. Each change compares with the athlete’s most recent earlier graded result in this campaign. Points changes already account for direction; raw changes are labelled improved or declined by the test’s direction (a faster sprint is an improvement even though the time went down).') }}</p>
@endsection
