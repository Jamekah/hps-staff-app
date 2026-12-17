@extends('reports.layout')
@use('App\Reports\ReportFormat')

@section('title', __('Session report'))

@section('content')
    <h1>{{ $session->title }}</h1>
    <table class="meta">
        <tr><td class="label">{{ __('Campaign') }}</td><td>{{ $campaign->name }}</td></tr>
        <tr><td class="label">{{ __('Team') }}</td><td>{{ $campaign->team->name }} · {{ $campaign->team->sport }}</td></tr>
        <tr><td class="label">{{ __('Session') }}</td><td>@if ($number){{ 'S'.$number }} · @endif{{ $session->session_date->format('j F Y') }} · {{ $session->status->label() }}</td></tr>
        <tr><td class="label">{{ __('Battery') }}</td><td>{{ $campaign->tests->pluck('name')->join(', ') }}</td></tr>
        <tr><td class="label">{{ __('Participants') }}</td><td>{{ trans_choice(':count with results|:count with results', $rows->count()) }}@if ($noData->isNotEmpty()) · {{ trans_choice(':count with no results recorded|:count with no results recorded', $noData->count()) }}@endif</td></tr>
    </table>

    <h2>{{ __('Distribution of overall grades') }}</h2>
    <div class="chart"><img src="{{ $distributionChart }}" style="width:105mm;" alt="{{ __('Athletes by overall grade') }}"></div>

    <h2>{{ __('Results by athlete') }}</h2>
    @foreach ($rows as $row)
        @php($result = $row['result'])
        <div class="block">
            <h3>
                {{ $row['athlete']->full_name }}
                @if ($row['archived'])<span class="tag">{{ __('removed from session') }}</span>@endif
                @if ($row['athlete']->trashed())<span class="tag">{{ __('archived athlete') }}</span>@endif
            </h3>
            <div class="totals">
                <span class="muted">{{ __('Graded as') }}</span> {{ $result->gender }}
                &nbsp;·&nbsp; <span class="muted">{{ __('Acquired') }}</span> {{ ReportFormat::points($result->acquired) }}
                / <span class="muted">{{ __('maximum') }}</span> {{ $result->maximum }}
                @if ($result->overall_grade !== null)
                    &nbsp;·&nbsp; <span class="muted">{{ __('Total') }}</span> <strong>{{ ReportFormat::percent($result->total_percent) }}</strong>
                    &nbsp;·&nbsp; <span class="swatch" style="background: {{ $gradeColours[$result->overall_grade] ?? $c['ink-400'] }};"></span><strong>{{ $result->overall_grade }}</strong>
                @else
                    &nbsp;·&nbsp; <span class="flag">{{ __('No test could be graded') }}</span>
                @endif
            </div>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Test') }}</th>
                        <th>{{ __('Side') }}</th>
                        <th>{{ __('Trials') }}</th>
                        <th>{{ __('Result') }}</th>
                        <th>{{ __('Grade') }}</th>
                        <th>{{ __('Score') }}</th>
                        <th>{{ __('Benchmark') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($row['tests'] as $test)
                        @foreach ($test['result']->sides as $side)
                            <tr>
                                @if ($loop->first)
                                    <td rowspan="{{ count($test['result']->sides) }}">
                                        {{ $test['test']?->name }}
                                        <div class="small muted">
                                            @if ($test['result']->performed){{ ReportFormat::points($test['result']->contribution) }} / {{ $test['result']->score_max }} {{ __('pts') }}@else{{ __('not scored') }}@endif
                                        </div>
                                        @if ($test['flag'])<div class="small flag">{{ $test['flag'] }}</div>@endif
                                    </td>
                                @endif
                                <td>{{ $side['side'] === 'N' ? '—' : $side['side'] }}</td>
                                <td class="small">{{ ReportFormat::trials($side['trials'] ?? []) ?: '—' }}</td>
                                <td class="nowrap">{{ $side['result'] === null ? __('not done') : $side['result'].' '.$test['test']?->unit }}</td>
                                <td class="nowrap">@if ($side['grade'])<span class="swatch" style="background: {{ $gradeColours[$side['grade']] ?? $c['ink-400'] }};"></span>{{ $side['grade'] }}@else<span class="muted">—</span>@endif</td>
                                <td>{{ $side['grade'] ? $side['score'] : '—' }}</td>
                                <td class="small">{{ $test['benchmark'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    @if ($noData->isNotEmpty())
        <h2>{{ __('No results recorded') }}</h2>
        <p class="muted">{{ $noData->join(', ') }} — {{ __('not scored (never counted as 0%).') }}</p>
    @endif
@endsection
