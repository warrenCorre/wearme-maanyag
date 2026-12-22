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
    $class = fn (mixed $value, string $format): string => ($format === 'text' && $value !== '-' ? '' : 'num')
        .(str_ends_with($format, '_change') && $value != 0 ? ($value > 0 ? ' up' : ' down') : '');
@endphp
<body>
    @include('reports.exports._header', ['title' => $report['title']])

    @if ($report['points'] !== [])
        <div class="points">
            <p class="heading">Main points</p>
            <table>
                @foreach ($report['points'] as $point)
                    <tr><td class="dot">&bull;</td><td>{{ $point }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    @if ($report['notes'] ?? null)
        <div class="notes">
            <p class="heading">Maanyag's notes</p>
            <table>
                @foreach ($report['notes']['items'] as $note)
                    <tr><td class="dot">{{ $loop->iteration }}.</td><td>{{ $note }}</td></tr>
                @endforeach
            </table>
            <p class="by">Written by AI from the figures in this file on {{ $report['notes']['written'] }}. Use your own judgement before acting on them.</p>
        </div>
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
                        <td width="25%"><p class="label">{{ $label }}</p><p class="value">{{ $display($value, $format) }}</p></td>
                    @endforeach
                </tr></table>
            @else
                @isset($charts[$section['name']])
                    <img class="chart" src="data:image/png;base64,{{ $charts[$section['name']] }}" alt="">
                @endisset
                <table class="report">
                    <thead><tr>
                        @foreach ($section['columns'] as $index => $column)
                            <th class="{{ $section['rows'][0][$index][1] === 'text' && ! str_ends_with($column, '%') ? '' : 'num' }}" @if (isset($section['widths'])) width="{{ round($section['widths'][$index] / array_sum($section['widths']) * 100) }}%" @elseif ($index === 0) width="26%" @endif>{{ $column }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($section['rows'] as $row)
                            <tr>
                                @foreach ($row as [$value, $format])
                                    <td class="{{ $class($value, $format) }}">{{ $display($value, $format) }}@if ($format === 'percent')<div class="track"><div style="width: {{ (int) $value }}%"></div></div>@endif</td>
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
