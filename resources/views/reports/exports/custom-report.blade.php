<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    @include('reports.exports._style')
    <style>
        .custom-report .scope { margin: 0 0 7px; color: #475569; font-size: 9px; }
        .custom-report .section-title { margin: 20px 0 3px; page-break-after: avoid; }
        .custom-report table.report tr { page-break-inside: avoid; }
        .custom-report table.report th.num { text-align: right; }
        .custom-report .chart { display: block; width: 100%; height: auto; margin-bottom: 8px; }
    </style>
</head>
@php
    $display = fn (mixed $value, string $format): string => match ($format) {
        'money' => number_format((float) $value, 2),
        'count' => number_format((int) $value),
        'percent' => $value.'%',
        'money_change' => ($value > 0 ? '+' : '').number_format((float) $value, 2),
        'count_change' => ($value > 0 ? '+' : '').number_format((int) $value),
        'percent_change' => ($value > 0 ? '+' : '').$value.'%',
        default => (string) $value,
    };
    $class = fn (string $format): string => $format === 'text' ? '' : 'num';
@endphp
<body class="custom-report">
    <table class="topbar" cellpadding="0" cellspacing="0"><tr><td>&nbsp;</td></tr></table>
    <table class="header" cellpadding="0" cellspacing="0">
        <tr>
            <td width="65%">
                <h1>Wear Me Maanyag</h1>
                <p class="tagline">{{ $report['title'] }}</p>
            </td>
            <td width="35%" class="header-meta">Generated<br>{{ $generatedAt->format('M j, Y · g:i A') }}</td>
        </tr>
    </table>

    <p class="context-line">
        @if ($report['period'])<span class="label">Dates</span> {{ $report['period'] }}@if ($report['compared_with']), compared with {{ $report['compared_with'] }}@endif<br>@endif
        @if ($report['filter'])<span class="label">Only</span> {{ $report['filter'] }}<br>@endif
        Amounts are in PHP.
    </p>

    @foreach ($report['sections'] as $section)
        <p class="section-title">{{ $section['title'] }}</p>
        <p class="scope">{{ $section['scope'] }}</p>

        @if ($section['rows'] === [])
            <div class="note">{{ $section['empty'] }}</div>
        @else
            @isset($charts[$section['name']])
                <img class="chart" src="data:image/png;base64,{{ $charts[$section['name']] }}" alt="" width="520">
            @endisset
            <table class="report" cellspacing="0" cellpadding="0">
                <thead><tr>
                    @foreach ($section['columns'] as $index => $column)
                        <th class="{{ $class($section['rows'][0][$index][1]) }}" @if ($index === 0) width="28%" @endif>{{ $column }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach ($section['rows'] as $row)
                        <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
                            @foreach ($row as [$value, $format])<td class="{{ $class($format) }}">{{ $display($value, $format) }}</td>@endforeach
                        </tr>
                    @endforeach
                    @isset($section['total'])
                        <tr class="total-row">
                            @foreach ($section['total'] as [$value, $format])<td class="{{ $class($format) }}">{{ $display($value, $format) }}</td>@endforeach
                        </tr>
                    @endisset
                </tbody>
            </table>
        @endif
    @endforeach

    <p class="footer">Calculated from the store records by Wear Me Maanyag.</p>
</body>
</html>
