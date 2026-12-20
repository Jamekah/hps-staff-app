@extends('reports.layout')

@section('title', __('Session graphs'))

@section('content')
    <h1>{{ $session->title }} · {{ __('Graphs') }}</h1>
    <table class="meta">
        <tr><td class="label">{{ __('Campaign') }}</td><td>{{ $campaign->name }}</td></tr>
        <tr><td class="label">{{ __('Team') }}</td><td>{{ $campaign->team->name }} · {{ $campaign->team->sport }}</td></tr>
        <tr><td class="label">{{ __('Session') }}</td><td>@if ($number){{ 'S'.$number }} · @endif{{ $session->session_date->format('j F Y') }} · {{ $session->status->label() }}</td></tr>
        <tr><td class="label">{{ __('Athletes') }}</td><td>{{ trans_choice(':count with results|:count with results', $athletes) }}</td></tr>
    </table>

    <h2>{{ __('Distribution of overall grades') }}</h2>
    <div class="chart"><img src="{{ $distributionChart }}" style="width:105mm;" alt="{{ __('Athletes by overall grade') }}"></div>

    @foreach ($tests as $section)
        @foreach ($section['graphs'] as $graph)
            <div class="block">
                <h2>{{ $section['test']->name }} · {{ $graph['gender'] }}</h2>
                <p class="small muted">{{ trans_choice(':count athlete|:count athletes', $graph['count']) }}@if ($graph['note']) · {{ $graph['note'] }}@endif</p>
                <div class="chart"><img src="{{ $graph['chart'] }}" style="width:150mm;" alt="{{ $section['test']->name }}, {{ $graph['gender'] }}"></div>
            </div>
        @endforeach
    @endforeach

    @if ($tests->isEmpty())
        <p class="muted">{{ __('No test results were recorded in this session.') }}</p>
    @endif
@endsection
