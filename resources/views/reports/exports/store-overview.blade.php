<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Store Overview</title>
    @include('reports.exports._style')
    <style>
        .store-overview .section-title { margin: 13px 0 4px; }
        .store-overview .cards .card { padding: 6px 11px 7px; }
        .store-overview table.report th, .store-overview table.report td { padding: 4px 9px; }
        .store-overview .cards.even .card { height: 52px; }
        .store-overview .activity-section { page-break-inside: avoid; }
    </style>
</head>
<body class="store-overview">
    @php($generatedAt = now('Asia/Manila'))
    @php($day = \Carbon\CarbonImmutable::parse($date)->format('M j, Y'))
    @include('reports.exports._header', ['title' => 'Store overview', 'when' => $day])

    <p class="context-line">
        Sales and recorded activity: {{ $day }}, Philippine time. Inventory and unpaid balances: current when opened.
        Best sellers: all recorded paid sales. Collection dates: scheduled dates, not confirmed actions.
        This is not a historical inventory or unpaid-balance report.
    </p>

    <p class="section-title">Recorded sales for {{ $day }}</p>
    <table class="cards">
        <tr>
            <td width="50%"><div class="card"><p class="label">Recorded sales</p><p class="value">₱{{ number_format($context['sales']['summary']['total_sales'], 2) }}</p><p class="note-line">Includes paid and unpaid transactions</p></div></td>
            <td width="50%"><div class="card"><p class="label">Transactions</p><p class="value">{{ number_format($context['sales']['summary']['transaction_count']) }}</p><p class="note-line">Recorded on this Philippine-time date</p></div></td>
        </tr>
    </table>

    <p class="section-title">Current inventory and unpaid balances</p>
    <table class="cards even">
        <tr>
            <td width="33%"><div class="card"><p class="label">Active products</p><p class="value">{{ number_format($context['inventory']['stats']['product_count']) }}</p><p class="note-line">{{ number_format($context['inventory']['stats']['total_units']) }} units in stock</p></div></td>
            <td width="33%"><div class="card"><p class="label">Stock value</p><p class="value">₱{{ number_format($context['inventory']['stats']['stock_value'], 2) }}</p></div></td>
            <td width="34%"><div class="card"><p class="label">Outstanding balances</p><p class="value">₱{{ number_format($context['unpaid_summary']['outstanding_balance'], 2) }}</p><p class="note-line">{{ number_format($context['unpaid_summary']['pending_transaction_count']) }} pending sales</p></div></td>
        </tr>
    </table>

    <p class="section-title">Current low-stock products (up to 10)</p>
    @if (empty($context['inventory']['low_stock_products']))
        <div class="note">No low-stock products in the current snapshot.</div>
    @else
        <table class="report">
            <thead><tr><th>Product</th><th class="num">Units</th><th class="num">Threshold</th></tr></thead>
            <tbody>
                @foreach ($context['inventory']['low_stock_products'] as $product)
                    <tr>
                        <td>{{ $product['product_name'] }}</td><td class="num">{{ $product['quantity'] }}</td><td class="num">{{ $product['low_stock_threshold'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="section-title">All-time best sellers by paid units (up to 5)</p>
    @if (empty($context['best_sellers']))
        <div class="note">No recorded paid sales to rank.</div>
    @else
        <table class="report">
            <thead><tr><th>Product</th><th class="num">Paid units</th></tr></thead>
            <tbody>
                @foreach ($context['best_sellers'] as $product)
                    <tr>
                        <td>{{ $product['product_name'] }}</td><td class="num">{{ $product['units_sold'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="section-title">Scheduled collection dates (up to 10)</p>
    @if (empty($context['collection_dates']))
        <div class="note">No active products have a recorded collection date.</div>
    @else
        <table class="report">
            <thead><tr><th>Product</th><th>Scheduled date</th></tr></thead>
            <tbody>
                @foreach ($context['collection_dates'] as $product)
                    <tr>
                        <td>{{ $product['product_name'] }}</td><td>{{ \Carbon\CarbonImmutable::parse($product['collection_date'])->format('M j, Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="activity-section">
        <p class="section-title">Recorded activity for {{ $day }}</p>
        <div class="note activity-note">
            @foreach (explode("\n", $activity) as $line)
                <p>{{ str_replace('**', '', $line) }}</p>
            @endforeach
        </div>
    </div>

</body>
</html>
