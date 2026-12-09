<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Inventory Report</title>
    @include('reports.exports._style')
</head>
<body>
    @php($generatedAt = now('Asia/Manila'))
    <table class="topbar" cellpadding="0" cellspacing="0">
        <tr><td>&nbsp;</td></tr>
    </table>

    <table class="header" cellpadding="0" cellspacing="0">
        <tr>
            <td width="65%">
                <h1>Wear Me Maanyag</h1>
                <p class="tagline">Thrift Store &middot; Inventory Report</p>
            </td>
            <td width="35%" class="header-meta">
                Generated<br>
                {{ $generatedAt->format('M j, Y • H:i') }}
            </td>
        </tr>
    </table>

    <p class="context-line">
        <span class="label">Scope</span><br>
        Complete inventory: stock overview, low-stock details, active products, and all non-sales adjustments
    </p>

    <table class="cards" cellspacing="8" cellpadding="0">
        <tr>
            <td width="25%">
                <p class="card-label">Active Products</p>
                <p class="card-value">{{ number_format($stats['product_count']) }}</p>
            </td>
            <td width="25%">
                <p class="card-label">Units in Stock</p>
                <p class="card-value">{{ number_format($stats['total_units']) }}</p>
            </td>
            <td width="25%">
                <p class="card-label">Stock Value</p>
                <p class="card-value">PHP {{ number_format($stats['stock_value'], 2) }}</p>
            </td>
            <td width="25%" class="{{ $lowStockCount > 0 ? 'warn' : '' }}">
                <p class="card-label">Low Stock</p>
                <p class="card-value">{{ $lowStockCount }}</p>
                <p class="card-note">at or below reorder level</p>
            </td>
        </tr>
    </table>

    @if (isset($stockChartImage))
        <div class="chart-block">
            <p class="section-title">Top 10 Active Products by Units in Stock</p>
            <p>Graph shows up to 10 active products; the tables below include the full inventory.</p>
            <img src="data:image/png;base64,{{ $stockChartImage }}" alt="Top 10 active products by units in stock" width="520">
        </div>
    @endif

    <p class="section-title">Low-Stock Details</p>

    @if ($lowStockProducts->isEmpty())
        <div class="note">No low-stock products.</div>
    @else
        <table class="report" cellpadding="0" cellspacing="0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Collection Date</th>
                    <th class="num">Quantity</th>
                    <th class="num">Reorder At</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lowStockProducts as $product)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
                        <td>{{ $product->product_code }}</td>
                        <td>{{ $product->product_name }}</td>
                        <td>{{ $product->category?->category_name ?? 'Uncategorized' }}</td>
                        <td>{{ $product->collection_date?->toDateString() ?? 'Not recorded' }}</td>
                        <td class="num">{{ $product->quantity }}</td>
                        <td class="num">{{ $product->low_stock_threshold }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="section-title">All Active Products</p>

    @if ($products->isEmpty())
        <div class="note">No active products yet.</div>
    @else
        <table class="report" cellpadding="0" cellspacing="0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Collection Date</th>
                    <th class="num">Price (PHP)</th>
                    <th class="num">Qty</th>
                    <th class="num">Reorder</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $product)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
                        <td>{{ $product->product_code }}</td>
                        <td>{{ $product->product_name }}</td>
                        <td>{{ $product->category?->category_name ?? 'Uncategorized' }}</td>
                        <td>{{ $product->collection_date?->toDateString() ?? 'Not recorded' }}</td>
                        <td class="num">{{ number_format((float) $product->price, 2) }}</td>
                        <td class="num">{{ $product->quantity }}</td>
                        <td class="num">{{ $product->low_stock_threshold }}</td>
                        <td>{{ $product->quantity <= 0 ? 'Out of Stock' : ($product->quantity <= $product->low_stock_threshold ? 'Low Stock' : 'OK') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="section-title">Stock Adjustment History</p>
    <p>Non-sales stock changes, including archived products.</p>

    @if ($adjustments->isEmpty())
        <div class="note">No non-sales stock adjustments recorded yet.</div>
    @else
        <table class="report" cellpadding="0" cellspacing="0">
            <thead>
                <tr>
                    <th>Recorded</th>
                    <th>Product</th>
                    <th>Change</th>
                    <th class="num">Before</th>
                    <th class="num">After</th>
                    <th>Reason</th>
                    <th>Owner</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($adjustments as $adjustment)
                    <tr class="{{ $loop->index % 2 === 1 ? 'alt' : '' }}">
                        <td>{{ $adjustment->created_at->setTimezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                        <td>{{ $adjustment->product?->product_name ?? 'Unknown product' }}</td>
                        <td>{{ $adjustment->direction === 'increase' ? '+' : '-' }}{{ $adjustment->quantity }}</td>
                        <td class="num">{{ $adjustment->quantity_before }}</td>
                        <td class="num">{{ $adjustment->quantity_after }}</td>
                        <td>{{ $adjustment->reason }}</td>
                        <td>{{ $adjustment->adjustedBy?->name ?? 'Unknown owner' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="footer">
        This report was generated automatically by Wear Me Maanyag &middot;
        {{ $generatedAt->format('M j, Y H:i') }}
    </p>
</body>
</html>
