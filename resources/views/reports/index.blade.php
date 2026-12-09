@extends('layouts.app')

@section('title', 'Reports - Wear Me Maanyag')
@section('page_title', 'Reports')
@section('page_description', 'Sales and inventory reports with daily, weekly, monthly, and yearly views.')

@section('content')
    <script>
        window.maanyagReportData = {!! Js::from([
            'labels' => $trend['labels'],
            'totals' => $trend['totals'],
            'highlightLast' => $period === 'daily',
            'inventory' => [
                'labels' => $stockChart['labels'],
                'stock' => $stockChart['stock'],
                'sold' => $stockChart['sold'],
            ],
        ]) !!};
    </script>

    <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-bold text-rose-600">Report Period</p>
                <p class="mt-1 text-lg font-bold text-slate-900">
                    {{ $report['start']->format('M j, Y') }} @if ($period !== 'daily') &ndash; {{ $report['end']->format('M j, Y') }} @endif
                </p>
            </div>

            <form class="flex flex-wrap items-end gap-3" method="GET" action="{{ route('reports.index') }}">
                <div>
                    <label class="block text-xs font-bold text-slate-500" for="period">Period</label>
                    <select class="mt-1 rounded-xl border border-rose-200 bg-white px-3 py-2 text-sm font-bold text-slate-900 focus:outline-none focus:ring-4 focus:ring-rose-200" id="period" name="period">
                        @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('period', $period) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500" for="date">Date</label>
                    <input class="mt-1 rounded-xl border border-rose-200 bg-white px-3 py-2 text-sm font-bold text-slate-900 focus:outline-none focus:ring-4 focus:ring-rose-200" id="date" name="date" type="date" value="{{ old('date', $date) }}">
                </div>

                <button class="rounded-xl border border-rose-600 bg-rose-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-rose-700" type="submit">Apply</button>
            </form>
        </div>

        @if ($errors->any())
            <p class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
                {{ $errors->first() }}
            </p>
        @endif
    </section>

    <div class="mt-6 flex flex-wrap gap-3" role="tablist" aria-label="Report type">
        <button class="report-tab rounded-xl border border-rose-200 px-5 py-2 text-sm font-bold transition" id="sales-tab-button" type="button" role="tab" aria-selected="true" aria-controls="sales-report-panel">Sales Reports</button>
        <button class="report-tab rounded-xl border border-rose-200 px-5 py-2 text-sm font-bold transition" id="inventory-tab-button" type="button" role="tab" aria-selected="false" aria-controls="inventory-report-panel">Inventory Reports</button>
    </div>

    <div class="mt-5" id="sales-report-panel" role="tabpanel" aria-labelledby="sales-tab-button">
        <section class="grid gap-5 sm:grid-cols-3">
            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Total Sales</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ Number::currency($report['summary']['total_sales'], 'PHP') }}</p>
                <p class="mt-2 text-sm font-medium text-slate-500">for the selected period</p>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Transactions</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ $report['summary']['transaction_count'] }}</p>
                <p class="mt-2 text-sm font-medium text-slate-500">recorded sale{{ $report['summary']['transaction_count'] === 1 ? '' : 's' }}</p>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Average Sale</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ Number::currency($report['summary']['average_sale'], 'PHP') }}</p>
                <p class="mt-2 text-sm font-medium text-slate-500">per transaction</p>
            </div>
        </section>

        <div class="mt-5 grid gap-5 lg:grid-cols-3">
            <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card lg:col-span-2">
                <h2 class="text-lg font-bold text-slate-900">Revenue Trend</h2>
                <p class="mt-1 text-xs font-bold text-rose-600">
                    @switch($period)
                        @case('daily') Last 7 days, ending on the selected date @break
                        @case('weekly') Daily sales - week @break
                        @case('monthly') Daily sales - month @break
                        @default Monthly sales - year
                    @endswitch
                </p>
                @if (array_sum($trend['totals']) > 0)
                    <div class="mt-4 h-64 sm:h-72">
                        <canvas id="reportSalesChart" aria-label="Sales chart for the selected period" role="img"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-64 items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50 px-6 text-center sm:h-72">
                        <p class="text-sm font-semibold text-slate-600">No sales recorded in this range.</p>
                    </div>
                @endif
            </section>

            <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <h2 class="text-lg font-bold text-slate-900">Summary</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total Revenue</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['total_sales'], 'PHP') }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total Transactions</dt><dd class="font-bold tabular-nums text-slate-900">{{ $report['summary']['transaction_count'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Average Sale</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['average_sale'], 'PHP') }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3 border-t-2 border-slate-100 pt-3"><dt class="font-semibold text-slate-500">Available Stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format($inventoryStats['total_units']) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Low-Stock Products</dt><dd class="font-bold tabular-nums text-slate-900">{{ $lowStockCount }}</dd></div>
                </dl>
            </section>
        </div>

        <section class="mt-5 rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><p class="text-sm font-bold text-rose-600">Sales Breakdown</p><p class="mt-1 text-xs font-medium text-slate-500">Exports follow the Period and Date chosen above.</p></div>
                <div class="flex flex-wrap gap-2">
                    <a class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-700 hover:text-white" href="{{ route('reports.sales.export', ['period' => $period, 'date' => $date, 'format' => 'pdf']) }}">Export PDF</a>
                    <a class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-700 hover:text-white" href="{{ route('reports.sales.export', ['period' => $period, 'date' => $date, 'format' => 'excel']) }}">Export Excel</a>
                </div>
            </div>

            @if (empty($report['rows']))
                <p class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">No sales recorded for this period.</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="stack-table w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-rose-100 text-xs font-bold text-slate-500">
                                <th class="py-3 pr-4">Date</th>
                                <th class="py-3 pr-4 text-right">Transactions</th>
                                <th class="py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($report['rows'] as $row)
                                <tr>
                                    <td data-label="Date" class="py-3 pr-4 font-bold text-slate-900">{{ $row['label'] }}</td>
                                    <td data-label="Transactions" class="py-3 pr-4 text-right font-semibold tabular-nums text-slate-700">{{ $row['transactions'] }}</td>
                                    <td data-label="Total" class="py-3 text-right font-bold tabular-nums text-slate-900">{{ Number::currency($row['total'], 'PHP') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <div class="mt-5 hidden" id="inventory-report-panel" role="tabpanel" aria-labelledby="inventory-tab-button">
        <section class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Active Products</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ number_format($inventoryStats['product_count']) }}</p>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Units in Stock</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ number_format($inventoryStats['total_units']) }}</p>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Stock Value</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ Number::currency($inventoryStats['stock_value'], 'PHP') }}</p>
            </div>

            <div class="rounded-2xl border border-rose-200 {{ $lowStockCount > 0 ? 'bg-rose-50' : 'bg-white' }} p-6 shadow-card">
                <p class="text-sm font-bold text-rose-600">Low Stock</p>
                <p class="mt-3 text-3xl font-bold tabular-nums">{{ $lowStockCount }}</p>
                <p class="mt-2 text-sm font-medium text-slate-500">product{{ $lowStockCount === 1 ? '' : 's' }} at or below reorder level</p>
            </div>
        </section>

        <div class="mt-5 grid gap-5 lg:grid-cols-3">
            <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card lg:col-span-2">
                <h2 class="text-lg font-bold text-slate-900">Stock vs. Sold</h2>
                <p class="mt-1 text-xs font-bold text-rose-600">Top products by current stock, with {{ $period }} units sold</p>
                @if (count($stockChart['labels']) > 0)
                    <div class="mt-4 h-64 sm:h-72">
                        <canvas id="reportInventoryChart" aria-label="Current stock and units sold for the top products" role="img"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-64 items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50 px-6 text-center sm:h-72">
                        <p class="text-sm font-semibold text-slate-600">No active products yet.</p>
                    </div>
                @endif
            </section>

            <section class="rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
                <h2 class="text-lg font-bold text-slate-900">Summary</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Available Stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format($inventoryStats['total_units']) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Low-Stock Products</dt><dd class="font-bold tabular-nums text-slate-900">{{ $lowStockCount }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Out of Stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ $products->where('quantity', '<=', 0)->count() }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3 border-t-2 border-slate-100 pt-3"><dt class="font-semibold text-slate-500">Units Sold ({{ ucfirst($period) }})</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format(array_sum($soldQuantities)) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Revenue ({{ ucfirst($period) }})</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['total_sales'], 'PHP') }}</dd></div>
                </dl>
            </section>
        </div>

        <section class="mt-5 rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-bold text-rose-600">All Active Products</p>
                    <p class="mt-1 text-sm font-medium text-slate-500">Full inventory list with reorder levels. Sold Qty. follows the Period and Date chosen above.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-700 hover:text-white" href="{{ route('reports.inventory.export', ['period' => $period, 'date' => $date, 'format' => 'pdf']) }}">Export PDF</a>
                    <a class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-bold text-slate-900 transition hover:bg-rose-700 hover:text-white" href="{{ route('reports.inventory.export', ['period' => $period, 'date' => $date, 'format' => 'excel']) }}">Export Excel</a>
                    <a class="rounded-xl border border-rose-600 bg-rose-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-rose-700" href="{{ route('products.index') }}">Manage Products</a>
                </div>
            </div>

            @if ($products->isEmpty())
                <p class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">No active products yet.</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="stack-table w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-rose-100 text-xs font-bold text-slate-500">
                                <th class="py-3 pr-4">Code</th>
                                <th class="py-3 pr-4">Product</th>
                                <th class="py-3 pr-4">Category</th>
                                <th class="py-3 pr-4">Collection Date</th>
                                <th class="py-3 pr-4 text-right">Price</th>
                                <th class="py-3 pr-4 text-right">Qty</th>
                                <th class="py-3 pr-4 text-right">Reorder At</th>
                                <th class="py-3 pr-4 text-right">Sold Qty. ({{ ucfirst($period) }})</th>
                                <th class="py-3 text-right">Stock Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($products as $product)
                                @php($isLowStock = $product->quantity <= $product->low_stock_threshold)
                                <tr class="{{ $isLowStock ? 'bg-amber-50' : '' }}">
                                    <td data-label="Code" class="py-3 pr-4 font-bold tabular-nums text-slate-900">{{ $product->product_code }}</td>
                                    <td data-label="Product" class="py-3 pr-4 font-bold text-slate-900">{{ $product->product_name }}</td>
                                    <td data-label="Category" class="py-3 pr-4 font-medium text-slate-600">{{ $product->category?->category_name ?? 'Uncategorized' }}</td>
                                    <td data-label="Collection Date" class="py-3 pr-4 font-medium tabular-nums text-slate-600">{{ $product->collection_date?->toDateString() ?? 'Not recorded' }}</td>
                                    <td data-label="Price" class="py-3 pr-4 text-right font-semibold tabular-nums text-slate-700">{{ Number::currency($product->price, 'PHP') }}</td>
                                    <td data-label="Qty" class="py-3 pr-4 text-right font-bold tabular-nums text-slate-900">{{ $product->quantity }}</td>
                                    <td data-label="Reorder At" class="py-3 pr-4 text-right font-semibold tabular-nums text-slate-600">{{ $product->low_stock_threshold }}</td>
                                    <td data-label="Sold Qty. ({{ ucfirst($period) }})" class="py-3 pr-4 text-right font-bold tabular-nums text-slate-900">{{ $soldQuantities[$product->id] ?? 0 }}</td>
                                    <td data-label="Stock Status" class="py-3 text-right">
                                        @if ($product->quantity <= 0)
                                            <span class="rounded-xl border border-rose-300 bg-rose-100 px-3 py-1 text-xs font-bold text-rose-800">Out of Stock</span>
                                        @elseif ($isLowStock)
                                            <span class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-1 text-xs font-bold text-rose-700">Low Stock</span>
                                        @else
                                            <span class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">OK</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <section class="mt-5 rounded-2xl border border-rose-200 bg-white p-6 shadow-card">
            <h2 class="text-sm font-bold text-rose-600">Stock Adjustment History</h2>
            <p class="mt-1 text-sm font-medium text-slate-500">Non-sales stock changes, including adjustments to archived products. Browse pages for the complete history.</p>

            @if ($adjustments->isEmpty())
                <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm font-medium text-slate-500">{{ $adjustments->total() === 0 ? 'No non-sales stock adjustments recorded yet.' : 'No adjustments on this page.' }}</p>
            @else
                <div class="mt-4 overflow-x-auto">
                    <table class="stack-table w-full min-w-[800px] text-left text-sm">
                        <thead class="border-b border-rose-100 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-3 py-3">Recorded</th>
                                <th class="px-3 py-3">Product</th>
                                <th class="px-3 py-3">Change</th>
                                <th class="px-3 py-3">Before</th>
                                <th class="px-3 py-3">After</th>
                                <th class="px-3 py-3">Reason</th>
                                <th class="px-3 py-3">Owner</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($adjustments as $adjustment)
                                <tr>
                                    <td data-label="Recorded" class="px-3 py-4 text-slate-600">{{ $adjustment->created_at->setTimezone('Asia/Manila')->format('M d, Y g:i A') }}</td>
                                    <td data-label="Product" class="px-3 py-4 font-bold text-slate-900">{{ $adjustment->product?->product_name ?? 'Unknown product' }}</td>
                                    <td data-label="Change" class="px-3 py-4 font-bold {{ $adjustment->direction === 'increase' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $adjustment->direction === 'increase' ? '+' : '-' }}{{ $adjustment->quantity }}</td>
                                    <td data-label="Before" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_before }}</td>
                                    <td data-label="After" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_after }}</td>
                                    <td data-label="Reason" class="px-3 py-4 font-medium text-slate-700">{{ $adjustment->reason }}</td>
                                    <td data-label="Owner" class="px-3 py-4 text-slate-600">{{ $adjustment->adjustedBy?->name ?? 'Unknown owner' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="mt-6">{{ $adjustments->links() }}</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const canvas = document.getElementById('reportSalesChart');

            if (canvas && window.Chart && window.maanyagReportData) {
                new window.Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: window.maanyagReportData.labels,
                        datasets: [{
                            label: 'Sales (PHP)',
                            data: window.maanyagReportData.totals,
                            backgroundColor: window.maanyagReportData.totals.map(function (_, index, all) {
                                return window.maanyagReportData.highlightLast && index !== all.length - 1 ? '#f8a9c5' : '#e5497f';
                            }),
                            borderRadius: 8,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { callback: (value) => '₱' + value.toLocaleString() },
                            },
                            x: {
                                ticks: { autoSkip: true, maxTicksLimit: 24 },
                            },
                        },
                    },
                });
            }

            let inventoryChart = null;
            function drawInventoryChart() {
                const canvas = document.getElementById('reportInventoryChart');
                const data = window.maanyagReportData && window.maanyagReportData.inventory;
                if (inventoryChart || !canvas || !window.Chart || !data) { return; }
                inventoryChart = new window.Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: data.labels,
                        datasets: [
                            { label: 'Current stock', data: data.stock, backgroundColor: '#a81f52', borderRadius: 6 },
                            { label: 'Units sold', data: data.sold, backgroundColor: '#f07aa4', borderRadius: 6 },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom' } },
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { ticks: { autoSkip: false, maxRotation: 45 } } },
                    },
                });
            }

            const tabs = [
                { button: document.getElementById('sales-tab-button'), panel: document.getElementById('sales-report-panel') },
                { button: document.getElementById('inventory-tab-button'), panel: document.getElementById('inventory-report-panel') },
            ];

            tabs.forEach(function (tab) {
                tab.button.addEventListener('click', function () {
                    tabs.forEach(function (other) {
                        const isActive = other === tab;
                        other.panel.classList.toggle('hidden', !isActive);
                        other.button.setAttribute('aria-selected', String(isActive));
                        other.button.classList.toggle('bg-rose-600', isActive);
                        other.button.classList.toggle('text-white', isActive);
                        other.button.classList.toggle('bg-white', !isActive);
                        other.button.classList.toggle('text-slate-900', !isActive);
                    });
                    if (tab.panel.id === 'inventory-report-panel') { drawInventoryChart(); }
                });
            });

            const showInventory = window.location.hash === '#inventory-report-panel'
                || new URLSearchParams(window.location.search).has('adjustments_page');

            tabs.forEach(function (tab, index) {
                const isActive = showInventory ? index === 1 : index === 0;
                tab.panel.classList.toggle('hidden', !isActive);
                tab.button.setAttribute('aria-selected', String(isActive));
                tab.button.classList.toggle('bg-rose-600', isActive);
                tab.button.classList.toggle('text-white', isActive);
                tab.button.classList.toggle('bg-white', !isActive);
                tab.button.classList.toggle('text-slate-900', !isActive);
            });
            if (showInventory) { drawInventoryChart(); }
        });
    </script>
@endpush
