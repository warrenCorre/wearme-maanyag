<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    @include('reports.exports._style')
</head>
@php
    $display = fn (mixed $value, string $format): string => match ($format) {
        'money' => '₱'.number_format((float) $value, 2),
        'count' => number_format((int) $value),
        'percent' => $value.'%',
        'money_change' => ($value > 0 ? '+' : ($value < 0 ? '-' : '')).'₱'.number_format(abs((float) $value), 2),
        'count_change' => ($value > 0 ? '+' : '').number_format((int) $value),
        'percent_change' => ($value > 0 ? '+' : '').$value.'%',
        default => (string) $value,
    };
    $class = fn (mixed $value, string $format): string => (in_array($format, ['text', 'date', 'datetime', 'status'], true) && $value !== '-' ? '' : 'num')
        .(str_ends_with($format, '_change') && $value != 0 ? ($value > 0 ? ' up' : ' down') : '');
@endphp
<body>
    @include('reports.exports._header', ['title' => $report['title'], 'when' => $report['period'] === null ? $generatedAt->format('M j, Y') : $report['period'].($report['compared_with'] === null ? '' : ' vs '.$report['compared_with'])])

    @if ($report['points'] !== [] || ($report['notes'] ?? null))
        <table class="pair"><tr>
            @if ($report['points'] !== [])
                <td class="half" @if ($report['notes'] ?? null) width="50%" style="padding-right: 5px;" @endif>
                    <div class="box">
                        <p class="heading">Main points</p>
                        <table>
                            @foreach ($report['points'] as $point)
                                <tr><td class="dot">&bull;</td><td>{{ $point }}</td></tr>
                            @endforeach
                        </table>
                    </div>
                </td>
            @endif
            @if ($report['notes'] ?? null)
                <td class="half" @if ($report['points'] !== []) width="50%" style="padding-left: 5px;" @endif>
                    <div class="box pinkbox">
                        <img class="bag" src="{{ \App\Services\ReportPdf::picture('report-maanyag.png') }}" alt="">
                        <p class="heading">Maanyag's notes</p>
                        @foreach ($report['notes']['items'] as $note)
                            <p style="margin-bottom: 4px; font-size: 9.5px;"><b style="color: #cc2a64;">{{ $loop->iteration }}.</b> {{ $note }}</p>
                        @endforeach
                        <p class="by">Written by AI from the figures in this file on {{ $report['notes']['written'] }}. Use your own judgement before acting on them.</p>
                    </div>
                </td>
            @endif
        </tr></table>
    @endif

    @foreach ($report['sections'] as $section)
        {{-- Short parts stay on one page; long lists may continue on the next, with their headings repeated. --}}
        <div class="section{{ count($section['rows']) <= 16 ? ' together' : '' }}">
            <h2>{{ $section['title'] }}</h2>
            <p class="scope">{{ $section['scope'] }}</p>

            @if ($section['rows'] === [])
                <p class="empty">{{ $section['empty'] }}</p>
            @elseif ($section['name'] === 'sales_totals' && ! $report['compared_with'])
                <table class="cards"><tr>
                    @foreach ($section['rows'] as [[$label], [$value, $format]])
                        <td width="25%"><div class="card"><p class="label">{{ $label }}</p><p class="value">{{ $display($value, $format) }}</p></div></td>
                    @endforeach
                </tr></table>
            @else
                @isset($charts[$section['name']])
                    <div class="chart-box"><img class="chart" src="data:image/png;base64,{{ $charts[$section['name']] }}" alt=""></div>
                @endisset
                <table class="report">
                    <thead><tr>
                        @foreach ($section['columns'] as $index => $column)
                            <th class="{{ in_array($section['rows'][0][$index][1], ['text', 'date', 'datetime', 'status'], true) && ! str_ends_with($column, '%') ? '' : 'num' }}" @if (isset($section['widths'])) width="{{ round($section['widths'][$index] / array_sum($section['widths']) * 100) }}%" @elseif ($index === 0) width="26%" @endif>{{ $column }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($section['rows'] as $row)
                            <tr>
                                @foreach ($row as [$value, $format])
                                    <td class="{{ $class($value, $format) }}">@if ($section['name'] === 'low_stock' && $loop->index === 2 && $value === 0)<span class="pill out">Sold out</span>&nbsp; @endif {{ $display($value, $format) }}@if ($format === 'percent')<div class="track"><div style="width: {{ (int) $value }}%"></div></div>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @isset($section['total'])
                            <tr class="total">
                                @foreach ($section['total'] as [$value, $format])<td class="{{ $class($value, $format) }}">{{ $display($value, $format) }}</td>@endforeach
                            </tr>
                        @endisset
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
</body>
</html>
