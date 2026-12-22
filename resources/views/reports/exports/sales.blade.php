<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Sales Report</title>
    @include('reports.exports._style')
</head>
<body>
    @php
        $generatedAt = now('Asia/Manila');
        $range = fn (string $period, array $report): string => match ($period) {
            'daily' => $report['start']->format('M j, Y'),
            'monthly' => $report['start']->format('F Y'),
            'yearly' => $report['start']->format('Y'),
            default => $report['start']->format('M j').' to '.$report['end']->format('M j, Y'),
        };
        $title = 'Sales report, '.(count($reports) === 1 ? $range(array_key_first($reports), reset($reports)) : 'all periods');
    @endphp
    @include('reports.exports._header', ['title' => $title])

    @if (count($reports) > 1)
        <p class="context-line">
            The day, week, month and year that include&nbsp;<b>{{ \Carbon\CarbonImmutable::parse($date)->format('M j, Y') }}</b>.
            These periods overlap; do not add their totals together.
        </p>
    @endif

    @foreach ($reports as $period => $report)
        <div class="report-section" @if (! $loop->first) style="page-break-before: always;" @endif>
            <p class="section-title">{{ ucfirst($period) }} sales, {{ $range($period, $report) }}</p>

            <table class="cards">
                <tr>
                    <td width="33%">
                        <p class="label">Total sales</p>
                        <p class="value">₱{{ number_format($report['summary']['total_sales'], 2) }}</p>
                        <p class="note-line">for this period</p>
                    </td>
                    <td width="33%">
                        <p class="label">Transactions</p>
                        <p class="value">{{ $report['summary']['transaction_count'] }}</p>
                        <p class="note-line">recorded sales</p>
                    </td>
                    <td width="34%">
                        <p class="label">Average sale</p>
                        <p class="value">₱{{ number_format($report['summary']['average_sale'], 2) }}</p>
                        <p class="note-line">per transaction</p>
                    </td>
                </tr>
            </table>

            @if (isset($chartImages[$period]))
                <div class="chart-block">
                    <p class="section-title">{{ ucfirst($period) }} sales graph</p>
                    @if (! empty($trendNote))
                        <p class="chart-note">{{ $trendNote }}</p>
                    @endif
                    <img class="chart" src="data:image/png;base64,{{ $chartImages[$period] }}" alt="{{ ucfirst($period) }} sales by time bucket">
                </div>
            @endif

            <p class="section-title">Sales breakdown</p>

            @if (empty($report['rows']))
                <div class="note">No sales recorded for this period.</div>
            @else
                <table class="report">
                    <thead>
                        <tr>
                            <th width="50%">Time or date</th>
                            <th width="20%" class="num">Transactions</th>
                            <th width="30%" class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td class="num">{{ $row['transactions'] }}</td>
                                <td class="num">₱{{ number_format($row['total'], 2) }}</td>
                            </tr>
                        @endforeach
                        <tr class="total">
                            <td>Total</td>
                            <td class="num">{{ $report['summary']['transaction_count'] }}</td>
                            <td class="num">₱{{ number_format($report['summary']['total_sales'], 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
</body>
</html>
