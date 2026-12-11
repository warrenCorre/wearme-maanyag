<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Inventory Report</title>
    @include('reports.exports._style')
</head>
<body>
    @php($generatedAt = now('Asia/Manila'))
    @php($soldQuantities = $soldQuantities ?? null)
    @php($soldLabel = $soldLabel ?? null)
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
        @if (! empty($soldLabel))
            <br>Sold Qty. covers {{ $soldLabel }}
        @endif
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
                    <th width="15%">Code</th>
                    <th width="27%">Product</th>
                    <th width="20%">Category</th>
                    <th width="16%">Collection Date</th>
                    <th width="11%" class="num">Quantity</th>
                    <th width="11%" class="num">Reorder At</th>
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
                    <th width="{{ $soldQuantities !== null ? 15 : 15 }}%">Code</th>
                    <th width="{{ $soldQuantities !== null ? 19 : 22 }}%">Product</th>
                    <th width="{{ $soldQuantities !== null ? 15 : 16 }}%">Category</th>
                    <th width="{{ $soldQuantities !== null ? 11 : 12 }}%">Collection Date</th>
                    <th width="{{ $soldQuantities !== null ? 9 : 10 }}%" class="num">Price (PHP)</th>
                    <th width="{{ $soldQuantities !== null ? 5 : 6 }}%" class="num">Qty</th>
                    <th width="7%" class="num">Reorder</th>
                    @if ($soldQuantities !== null)
                        <th width="5%" class="num">Sold</th>
                    @endif
                    <th width="{{ $soldQuantities !== null ? 14 : 12 }}%">Status</th>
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
                        @if ($soldQuantities !== null)
                            <td class="num">{{ $soldQuantities[$product->id] ?? 0 }}</td>
                        @endif
                        <td>{{ $product->quantity <= 0 ? 'Out of Stock' : ($product->quantity <= $product->low_stock_threshold ? 'Low Stock' : 'Available') }}</td>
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
                    <th width="16%">Recorded</th>
                    <th width="19%">Product</th>
                    <th width="8%">Change</th>
                    <th width="8%" class="num">Before</th>
                    <th width="8%" class="num">After</th>
                    <th width="25%">Reason</th>
                    <th width="16%">Owner</th>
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
