<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Store Overview</title>
    @include('reports.exports._style')
    <style>
        .store-overview .context-line { margin-top: 10px; }
        .store-overview .section-title { margin: 8px 0 4px; page-break-after: avoid; }
        .store-overview .cards { margin-top: 6px; }
        .store-overview .cards td { padding: 6px 8px; }
        .store-overview .cards .card-label { margin-bottom: 3px; }
        .store-overview .cards .card-note { margin-top: 2px; }
        .store-overview table.report th { padding: 5px 6px; }
        .store-overview table.report td { padding: 4px 6px; font-size: 10px; }
        .store-overview .activity-section { page-break-inside: avoid; }
        .store-overview .activity-note { margin-top: 5px; padding: 6px 8px; }
        .store-overview .activity-note p { margin: 0 0 3px; }
        .store-overview .activity-note p:last-child { margin-bottom: 0; }
    </style>
</head>
<body class="store-overview">
    @php($generatedAt = now('Asia/Manila'))
    <table class="topbar" cellpadding="0" cellspacing="0"><tr><td>&nbsp;</td></tr></table>
    <table class="header" cellpadding="0" cellspacing="0">
        <tr>
            <td width="65%">
                <h1>Wear Me Maanyag</h1>
                <p class="tagline">Thrift Store &middot; Current Store Overview</p>
            </td>
            <td width="35%" class="header-meta">Generated<br>{{ $generatedAt->format('M j, Y · g:i A') }} Philippine time</td>
        </tr>
    </table>

    <p class="context-line"><span class="label">Report scope</span><br>
        Sales and recorded activity: {{ $date }} Philippine time. Inventory and unpaid balances: current when opened.
        Best sellers: all recorded paid sales. Collection dates: scheduled dates, not confirmed actions.
        This is not a historical inventory or unpaid-balance report.
    </p>

    <p class="section-title">Recorded sales for {{ $date }}</p>
    <table class="cards" cellspacing="8" cellpadding="0">
        <tr>
            <td width="50%"><p class="card-label">Recorded sales</p><p class="card-value">PHP {{ number_format($context['sales']['summary']['total_sales'], 2) }}</p><p class="card-note">Includes paid and unpaid transactions</p></td>
            <td width="50%"><p class="card-label">Transactions</p><p class="card-value">{{ number_format($context['sales']['summary']['transaction_count']) }}</p><p class="card-note">Recorded on this Philippine-time date</p></td>
        </tr>
    </table>

    <p class="section-title">Current inventory and unpaid balances</p>
    <table class="cards" cellspacing="8" cellpadding="0">
        <tr>
            <td width="33%"><p class="card-label">Active products</p><p class="card-value">{{ number_format($context['inventory']['stats']['product_count']) }}</p><p class="card-note">{{ number_format($context['inventory']['stats']['total_units']) }} units in stock</p></td>
            <td width="33%"><p class="card-label">Stock value</p><p class="card-value">PHP {{ number_format($context['inventory']['stats']['stock_value'], 2) }}</p></td>
            <td width="34%"><p class="card-label">Outstanding balances</p><p class="card-value">PHP {{ number_format($context['unpaid_summary']['outstanding_balance'], 2) }}</p><p class="card-note">{{ number_format($context['unpaid_summary']['pending_transaction_count']) }} pending sales</p></td>
        </tr>
    </table>

    <p class="section-title">Current low-stock products (up to 10)</p>
    @if (empty($context['inventory']['low_stock_products']))
        <div class="note">No low-stock products in the current snapshot.</div>
    @else
        <table class="report" cellpadding="0" cellspacing="0">
            <thead><tr><th>Product</th><th class="num">Units</th><th class="num">Threshold</th></tr></thead>
            <tbody>
                @foreach ($context['inventory']['low_stock_products'] as $product)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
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
        <table class="report" cellpadding="0" cellspacing="0">
            <thead><tr><th>Product</th><th class="num">Paid units</th></tr></thead>
            <tbody>
                @foreach ($context['best_sellers'] as $product)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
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
        <table class="report" cellpadding="0" cellspacing="0">
            <thead><tr><th>Product</th><th>Scheduled date</th></tr></thead>
            <tbody>
                @foreach ($context['collection_dates'] as $product)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
                        <td>{{ $product['product_name'] }}</td><td>{{ $product['collection_date'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="activity-section">
        <p class="section-title">Recorded activity for {{ $date }}</p>
        <div class="note activity-note">
            @foreach (explode("\n", $activity) as $line)
                <p>{{ $line }}</p>
            @endforeach
        </div>
    </div>

</body>
</html>
