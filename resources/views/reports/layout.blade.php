{{-- Shared frame of the PDF Testing reports (ported from the Hub). Rendered by dompdf: plain
     CSS 2.1, no external assets, neutral ink only. The footer is fixed so it repeats on every page. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title') · {{ $organisation }}</title>
    <style>
        @page { margin: 16mm 14mm 32mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: {{ $c['ink'] }}; line-height: 1.35; }
        .footer { position: fixed; left: 0; right: 0; bottom: -26mm; height: 22mm; font-size: 6.8pt; color: {{ $c['ink-600'] }}; border-top: 1px solid {{ $c['ink-300'] }}; padding-top: 2mm; }
        .footer .caveat { color: {{ $c['ink'] }}; margin-bottom: 1.2mm; }
        .page-number:after { content: "Page " counter(page); }
        .masthead { width: 100%; border-bottom: 3px solid {{ $c['ink'] }}; padding-bottom: 2mm; margin-bottom: 4mm; }
        .masthead td { border: 0; padding: 0; vertical-align: middle; }
        .masthead img { height: 14mm; }
        .org { font-size: 10pt; font-weight: bold; color: {{ $c['ink'] }}; }
        .kind { font-size: 7.5pt; color: {{ $c['ink-700'] }}; text-transform: uppercase; letter-spacing: 0.6pt; }
        h1 { font-size: 15pt; color: {{ $c['ink'] }}; margin: 0 0 1mm; }
        h2 { font-size: 10.5pt; color: {{ $c['ink'] }}; margin: 5mm 0 2mm; padding-bottom: 1mm; border-bottom: 1.5px solid {{ $c['ink-400'] }}; }
        h3 { font-size: 9pt; color: {{ $c['ink'] }}; margin: 0 0 1mm; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { text-align: left; background: {{ $c['paper'] }}; color: {{ $c['ink'] }}; font-size: 7pt; font-weight: bold; padding: 1.2mm 1.4mm; }
        td { padding: 1.1mm 1.4mm; border-bottom: 0.6px solid {{ $c['ink-200'] }}; vertical-align: top; }
        .meta td { border: 0; padding: 0.6mm 2mm 0.6mm 0; }
        .meta td.label { color: {{ $c['ink-600'] }}; width: 26mm; }
        .muted { color: {{ $c['ink-600'] }}; }
        .small { font-size: 7pt; }
        .flag { color: {{ $c['ink-700'] }}; font-style: italic; }
        .nowrap { white-space: nowrap; }
        .swatch { display: inline-block; width: 2.2mm; height: 2.2mm; margin-right: 1mm; }
        .block { page-break-inside: avoid; margin-bottom: 4mm; }
        .totals { margin: 1mm 0 1.5mm; }
        .chart { margin: 1mm 0 2mm; }
        .tag { font-size: 6.8pt; color: {{ $c['ink-600'] }}; border: 0.6px solid {{ $c['ink-300'] }}; padding: 0.2mm 1mm; }
    </style>
</head>
<body>
    <div class="footer">
        <div class="caveat">
            <strong>{{ __('Comparability:') }}</strong>
            {{ __('grades and scores are relative to the athlete’s gender and the benchmark version used, and are comparable only within the same test, gender and benchmark version — each graded result shows the benchmark it was graded against. Raw results (times, distances, counts) are directly comparable.') }}
        </div>
        <table>
            <tr>
                <td style="border:0;padding:0;">{{ $organisation }} · {{ __('Generated :time (PNG time)', ['time' => $generatedAt]) }}</td>
                <td style="border:0;padding:0;text-align:right;" class="page-number"></td>
            </tr>
        </table>
    </div>

    <table class="masthead">
        <tr>
            @if ($logo)
                <td style="width:18mm;"><img src="{{ $logo }}" alt=""></td>
            @endif
            <td>
                <div class="org">{{ $organisation }}</div>
                <div class="kind">@yield('title')</div>
            </td>
        </tr>
    </table>

    @yield('content')
</body>
</html>
