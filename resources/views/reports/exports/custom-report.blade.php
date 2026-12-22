<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 36px 40px 58px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #24151d; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        p { margin: 0; }
        .num { text-align: right; }

        .header td { vertical-align: middle; padding: 0 0 12px; border-bottom: 2px solid #cc2a64; }
        .header .logo { width: 66px; }
        .header .logo img { width: 54px; height: 54px; }
        .store { font-size: 9px; font-weight: bold; color: #cc2a64; letter-spacing: 1px; text-transform: uppercase; }
        .header h1 { font-size: 16px; line-height: 1.25; margin: 2px 0 0; }
        .meta { width: 130px; font-size: 8.5px; line-height: 1.5; color: #7b6674; text-align: right; }

        .points { margin-top: 12px; background-color: #fff6f9; border-left: 4px solid #cc2a64; padding: 10px 14px; page-break-inside: avoid; }
        .points .heading { font-size: 10px; font-weight: bold; color: #a81f52; margin-bottom: 4px; }
        .points td { padding: 2px 0; font-size: 10px; line-height: 1.4; vertical-align: top; }
        .points .dot { width: 12px; color: #cc2a64; }

        .section { margin-top: 20px; }
        .together { page-break-inside: avoid; }
        .section h2 { font-size: 12px; margin: 0; color: #a81f52; page-break-after: avoid; }
        .scope { margin: 2px 0 7px; color: #7b6674; font-size: 8.5px; line-height: 1.4; page-break-after: avoid; }
        .chart { display: block; width: 714px; height: 196px; margin-bottom: 8px; }

        .cards td { width: 25%; background-color: #fff6f9; border: 4px solid #ffffff; border-width: 0 4px; padding: 10px 11px; }
        .cards .label { font-size: 8.5px; color: #7b6674; }
        .cards .value { font-size: 14px; font-weight: bold; margin-top: 3px; }

        table.report { table-layout: fixed; }
        table.report th { background-color: #ffe7ef; color: #6b1a3a; font-size: 8.5px; text-align: left; padding: 6px 7px; vertical-align: bottom; }
        table.report td { padding: 6px 7px; font-size: 9px; border-bottom: 1px solid #f6e2ea; word-wrap: break-word; }
        table.report th.num, table.report td.num { text-align: right; }
        table.report tr { page-break-inside: avoid; }
        table.report .total td { font-weight: bold; border-top: 1.5px solid #cc2a64; border-bottom: 0; background-color: #fff6f9; }
        .up { color: #047857; }
        .down { color: #b91c1c; }
        .track { height: 3px; margin-top: 3px; background-color: #ffe7ef; }
        .track div { height: 3px; background-color: #cc2a64; }
        .empty { background-color: #fff6f9; color: #7b6674; padding: 10px 12px; font-size: 9.5px; }

        .foot { position: fixed; bottom: -34px; left: 0; right: 0; font-size: 8px; color: #7b6674; border-top: 1px solid #f6e2ea; padding-top: 6px; }
        .foot .page:after { content: "Page " counter(page); }
    </style>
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
    <table class="foot"><tr><td>Calculated from the store records of Wear Me Maanyag</td><td class="num page"></td></tr></table>

    <table class="header">
        <tr>
            <td class="logo"><img src="data:image/png;base64,{{ $logo }}" alt=""></td>
            <td>
                <p class="store">Wear Me Maanyag</p>
                <h1>{{ $report['title'] }}</h1>
            </td>
            <td class="meta">Made on<br>{{ $generatedAt->format('M j, Y') }}<br>{{ $generatedAt->format('g:i A') }}</td>
        </tr>
    </table>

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
                        <td><p class="label">{{ $label }}</p><p class="value">{{ $display($value, $format) }}</p></td>
                    @endforeach
                </tr></table>
            @else
                @isset($charts[$section['name']])
                    <img class="chart" src="data:image/png;base64,{{ $charts[$section['name']] }}" alt="">
                @endisset
                <table class="report">
                    <thead><tr>
                        @foreach ($section['columns'] as $index => $column)
                            <th class="{{ $section['rows'][0][$index][1] === 'text' && ! str_ends_with($column, '%') ? '' : 'num' }}" @if ($index === 0) width="26%" @endif>{{ $column }}</th>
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
