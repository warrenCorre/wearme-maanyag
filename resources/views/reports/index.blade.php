@extends('layouts.app')

@section('title', 'Reports - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Reports')
@section('page_description', 'Sales and inventory reports with daily, weekly, monthly, and yearly views.')

@section('content')
    @php
        $rowHeading = match ($period) { 'daily' => 'Hour', 'yearly' => 'Month', default => 'Day' };
        $outOfStockCount = $products->where('quantity', '<=', 0)->count();
        $runningLowCount = $lowStockCount - $outOfStockCount;
        $tabClasses = 'h-10 rounded-full border px-5 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500 border-rose-200 bg-surface text-slate-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 aria-selected:border-transparent aria-selected:bg-rose-600 aria-selected:text-white aria-selected:shadow-card';
    @endphp
    <script>
        window.maanyagReportData = {!! Js::from([
            'labels' => $trend['labels'],
            'totals' => $trend['totals'],
            'highlightLast' => $period === 'daily',
            'period' => old('period', $period),
            'date' => old('date', $date),
            'inventory' => [
                'labels' => $stockChart['labels'],
                'stock' => $stockChart['stock'],
                'sold' => $stockChart['sold'],
            ],
        ]) !!};
    </script>

    <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-bold text-rose-600">Report period</p>
                <p class="mt-1 text-lg font-bold text-slate-900">
                    {{ $report['start']->format('M j, Y') }} @if ($period !== 'daily') &ndash; {{ $report['end']->format('M j, Y') }} @endif
                </p>
            </div>

            <form class="flex flex-wrap items-end gap-3" id="report-period-form" method="GET" action="{{ route('reports.index') }}" data-soft-keep>
                <fieldset>
                    <legend class="block text-xs font-bold text-slate-500">Period</legend>
                    <div class="mt-1 inline-flex rounded-xl border border-rose-200 bg-rose-50/60 p-1" data-period-switch>
                        @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $value => $label)
                            <label class="cursor-pointer">
                                <input class="peer sr-only" type="radio" name="period" value="{{ $value }}" @checked(old('period', $period) === $value)>
                                <span class="block rounded-lg px-3 py-1.5 text-sm font-bold text-slate-600 transition hover:text-rose-700 max-[22rem]:px-2 peer-checked:bg-surface peer-checked:text-rose-700 peer-checked:shadow-card peer-focus-visible:ring-2 peer-focus-visible:ring-rose-400">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div>
                    <label class="block text-xs font-bold text-slate-500" for="date">Date</label>
                    <input class="mt-1 rounded-xl border border-rose-200 bg-surface px-3 py-2 text-sm font-bold text-slate-900 focus:outline-none focus:ring-4 focus:ring-rose-200" id="date" name="date" type="date" value="{{ old('date', $date) }}">
                </div>

                <x-button type="submit" variant="outline">Apply</x-button>
            </form>
        </div>

        @if ($errors->any())
            <p class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
                {{ $errors->first() }}
            </p>
        @endif
    </section>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        <div class="flex flex-wrap gap-3" role="tablist" aria-label="Report type">
            <button class="report-tab {{ $tabClasses }}" id="sales-tab-button" type="button" role="tab" aria-selected="true" aria-controls="sales-report-panel">Sales Reports</button>
            <button class="report-tab {{ $tabClasses }}" id="inventory-tab-button" type="button" role="tab" aria-selected="false" tabindex="-1" aria-controls="inventory-report-panel">Inventory Reports</button>
        </div>
        <div class="ml-auto flex items-center gap-2" data-report-exports="0">
            <span class="text-xs font-bold text-slate-500">Export</span>
            <x-button variant="outline" size="sm" icon="file-text" aria-label="Export PDF" :href="route('reports.sales.export', ['period' => $period, 'date' => $date, 'format' => 'pdf'])">PDF</x-button>
            <x-button variant="outline" size="sm" icon="sheet" aria-label="Export Excel" :href="route('reports.sales.export', ['period' => $period, 'date' => $date, 'format' => 'excel'])">Excel</x-button>
        </div>
        <div class="ml-auto flex items-center gap-2 hidden" data-report-exports="1">
            <span class="text-xs font-bold text-slate-500">Export</span>
            <x-button variant="outline" size="sm" icon="file-text" aria-label="Export PDF" :href="route('reports.inventory.export', ['period' => $period, 'date' => $date, 'format' => 'pdf'])">PDF</x-button>
            <x-button variant="outline" size="sm" icon="sheet" aria-label="Export Excel" :href="route('reports.inventory.export', ['period' => $period, 'date' => $date, 'format' => 'excel'])">Excel</x-button>
        </div>
    </div>

    <div class="mt-5" id="sales-report-panel" role="tabpanel" aria-labelledby="sales-tab-button" data-soft-busy>
        <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-5">
            <x-stat-card class="max-sm:col-span-2" label="Total sales" :value="Number::currency($report['summary']['total_sales'], 'PHP')" hint="for the selected period" icon="trend" tone="alert" :index="0" />
            <x-stat-card label="Transactions" compact :value="$report['summary']['transaction_count']" :hint="'recorded sale'.($report['summary']['transaction_count'] === 1 ? '' : 's')" icon="receipt" :index="1" />
            <x-stat-card label="Average sale" compact :value="Number::currency($report['summary']['average_sale'], 'PHP')" hint="per transaction" icon="activity" :index="2" />
        </section>

        <div class="mt-5 grid gap-5 lg:grid-cols-3">
            <section class="flex min-w-0 flex-col rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 lg:col-span-2">
                <h2 class="text-lg font-bold text-slate-900">Revenue trend</h2>
                <p class="mt-1 text-xs font-bold text-rose-600">
                    @switch($period)
                        @case('daily') Last 7 days, ending on the selected date @break
                        @case('weekly') Sales per day in the selected week @break
                        @case('monthly') Sales per day in the selected month @break
                        @default Sales per month in the selected year
                    @endswitch
                </p>
                @if (array_sum($trend['totals']) > 0)
                    <div class="relative mt-4 min-h-64 flex-1 sm:min-h-72" id="report-sales-chart-frame" data-soft-keep>
                        <canvas class="absolute inset-0" id="reportSalesChart" aria-label="Sales chart for the selected period" role="img"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-64 flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-rose-200 bg-rose-50/40 px-6 text-center sm:h-72">
                        <x-maanyag-avatar mood="sleeping" size="72" framed aria-hidden="true" />
                        <p class="text-sm font-semibold text-slate-600">No sales recorded in this range.</p>
                        <p class="text-xs font-medium text-slate-500">Try a longer period, like Monthly or Yearly.</p>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
                <h2 class="text-lg font-bold text-slate-900">Summary</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total revenue</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['total_sales'], 'PHP') }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total transactions</dt><dd class="font-bold tabular-nums text-slate-900">{{ $report['summary']['transaction_count'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Average sale</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['average_sale'], 'PHP') }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3 border-t border-rose-100 pt-3"><dt class="font-semibold text-slate-500">Available stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format($inventoryStats['total_units']) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Low stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ $runningLowCount }}</dd></div>
                </dl>

                <div class="mt-5 border-t border-rose-100 pt-4">
                    <h3 class="text-sm font-bold text-slate-900">Most units sold</h3>
                    @if ($topSold->isEmpty())
                        <p class="mt-2 text-xs font-medium text-slate-500">Nothing sold in this period yet.</p>
                    @else
                        <ol class="mt-3 space-y-2 text-sm">
                            @foreach ($topSold as $product)
                                <li class="flex items-baseline justify-between gap-3">
                                    <span class="min-w-0 truncate font-semibold text-slate-700" title="{{ $product->product_name }}">{{ $loop->iteration }}. {{ $product->product_name }}</span>
                                    <span class="shrink-0 font-bold tabular-nums text-slate-900">{{ $soldQuantities[$product->id] }}</span>
                                </li>
                            @endforeach
                        </ol>
                        <p class="mt-3 text-xs font-medium text-slate-500">Paid and unpaid sales in this period.</p>
                    @endif
                </div>
            </section>
        </div>

        <section class="mt-5 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-lg font-bold text-slate-900">Sales breakdown</h2><p class="mt-1 text-xs font-medium text-slate-500">{{ $rowHeading }}s with at least one sale.</p></div>
            </div>

            @if (empty($report['rows']))
                <p class="mt-6 rounded-xl border border-dashed border-rose-200 bg-rose-50/40 px-4 py-3 text-sm font-semibold text-slate-600">No sales recorded for this period.</p>
            @else
                {{-- Three short columns fit any phone, so this one stays a table everywhere. --}}
                <div class="relative mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-rose-200 text-xs font-bold text-slate-500">
                                <th class="py-3 pr-4">{{ $rowHeading }}</th>
                                <th class="py-3 pr-4 text-right">Transactions</th>
                                <th class="py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-200/80">
                            @foreach ($report['rows'] as $row)
                                <tr>
                                    <td data-label="{{ $rowHeading }}" class="py-3 pr-4 font-bold text-slate-900">{{ $row['label'] }}</td>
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

    <div class="mt-5 hidden" id="inventory-report-panel" role="tabpanel" aria-labelledby="inventory-tab-button" data-soft-busy>
        <section class="grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-4">
            <x-stat-card label="Active products" compact :value="number_format($inventoryStats['product_count'])" icon="tag" :index="0" />
            <x-stat-card label="Units in stock" compact :value="number_format($inventoryStats['total_units'])" icon="package" :index="1" />
            <x-stat-card label="Stock value" compact :value="Number::currency($inventoryStats['stock_value'], 'PHP')" icon="peso" :index="2" />
            <x-stat-card label="Low stock" compact :value="$runningLowCount" :hint="$outOfStockCount.' more out of stock'" icon="alert" :tone="$lowStockCount > 0 ? 'alert' : 'default'" :index="3" />
        </section>

        <div class="mt-5 grid gap-5 lg:grid-cols-3">
            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 lg:col-span-2">
                <h2 class="text-lg font-bold text-slate-900">Stock vs. sold</h2>
                <p class="mt-1 text-xs font-bold text-rose-600">Top products by current stock, with {{ $period }} units sold</p>
                @if (count($stockChart['labels']) > 0)
                    <div class="mt-4 h-64 sm:h-72" id="report-inventory-chart-frame" data-soft-keep>
                        <canvas id="reportInventoryChart" aria-label="Current stock and units sold for the top products" role="img"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-64 items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50 px-6 text-center sm:h-72">
                        <p class="text-sm font-semibold text-slate-600">No active products yet.</p>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
                <h2 class="text-lg font-bold text-slate-900">Summary</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Available stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format($inventoryStats['total_units']) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Low stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ $runningLowCount }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Out of stock</dt><dd class="font-bold tabular-nums text-slate-900">{{ $outOfStockCount }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3 border-t border-rose-100 pt-3"><dt class="font-semibold text-slate-500">Units sold ({{ ucfirst($period) }})</dt><dd class="font-bold tabular-nums text-slate-900">{{ number_format(array_sum($soldQuantities)) }}</dd></div>
                    <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Revenue ({{ ucfirst($period) }})</dt><dd class="font-bold tabular-nums text-slate-900">{{ Number::currency($report['summary']['total_sales'], 'PHP') }}</dd></div>
                </dl>
            </section>
        </div>

        <section class="mt-5 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">All active products</h2>
                    <p class="mt-1 text-sm font-medium text-slate-500">Full inventory list with reorder levels. Sold qty. follows the period and date chosen above.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-button variant="outline" size="sm" icon="products" :href="route('products.index')" aria-label="Manage products">Products</x-button>
                </div>
            </div>

            @if ($products->isEmpty())
                <p class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">No active products yet.</p>
            @else
                {{-- Phones, tablets and small laptops: one line per product. --}}
                <ul class="mt-3 divide-y divide-rose-100 xl:hidden" aria-label="All active products">
                    @foreach ($products as $product)
                        @php($isOut = $product->quantity <= 0)
                        @php($isLowStock = $product->quantity <= $product->low_stock_threshold)
                        <x-list-row>
                            {{ $product->product_name }}
                            <x-slot:subtitle>{{ $product->product_code }} · {{ $product->category?->category_name ?? 'Uncategorized' }} · {{ Number::currency($product->price, 'PHP') }}</x-slot:subtitle>
                            <x-slot:aside>
                                <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isOut ? 'bg-rose-100 text-rose-700' : ($isLowStock ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700') }}">{{ $isOut ? 'Out' : $product->quantity.' left' }}<span class="sr-only">, reorder at {{ $product->low_stock_threshold }}</span></span>
                                <span class="text-[11px] font-semibold text-slate-500">{{ $soldQuantities[$product->id] ?? 0 }} sold</span>
                            </x-slot:aside>
                        </x-list-row>
                    @endforeach
                </ul>

                <div class="relative mt-4 overflow-x-auto max-xl:hidden">
                    <table class="stack-table w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-rose-200 text-xs font-bold text-slate-500">
                                <th class="py-3 pr-4">Code</th>
                                <th class="py-3 pr-4">Product</th>
                                <th class="py-3 pr-4">Category</th>
                                <th class="py-3 pr-4">Collection date</th>
                                <th class="py-3 pr-4 text-right">Price</th>
                                <th class="py-3 pr-4 text-right">Qty</th>
                                <th class="py-3 pr-4 text-right">Reorder at</th>
                                <th class="py-3 pr-4 text-right">Sold qty. ({{ ucfirst($period) }})</th>
                                <th class="py-3 text-right">Stock status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rose-200/80">
                            @foreach ($products as $product)
                                @php($isLowStock = $product->quantity <= $product->low_stock_threshold)
                                <tr class="{{ $isLowStock ? 'bg-amber-50' : '' }}">
                                    <td data-label="Code" class="py-3 pr-4 font-bold tabular-nums text-slate-900">{{ $product->product_code }}</td>
                                    <td data-label="Product" class="py-3 pr-4 font-bold text-slate-900">{{ $product->product_name }}</td>
                                    <td data-label="Category" class="py-3 pr-4 font-medium text-slate-600">{{ $product->category?->category_name ?? 'Uncategorized' }}</td>
                                    <td data-label="Collection date" class="whitespace-nowrap py-3 pr-4 font-medium tabular-nums text-slate-600">{{ $product->collection_date?->format('M d, Y') ?? 'Not recorded' }}</td>
                                    <td data-label="Price" class="py-3 pr-4 text-right font-semibold tabular-nums text-slate-700">{{ Number::currency($product->price, 'PHP') }}</td>
                                    <td data-label="Qty" class="py-3 pr-4 text-right font-bold tabular-nums text-slate-900">{{ $product->quantity }}</td>
                                    <td data-label="Reorder at" class="py-3 pr-4 text-right font-semibold tabular-nums text-slate-600">{{ $product->low_stock_threshold }}</td>
                                    <td data-label="Sold qty. ({{ ucfirst($period) }})" class="py-3 pr-4 text-right font-bold tabular-nums text-slate-900">{{ $soldQuantities[$product->id] ?? 0 }}</td>
                                    <td data-label="Stock status" class="py-3 text-right">
                                        <x-status-badge :status="$product->quantity <= 0 ? 'out_of_stock' : ($isLowStock ? 'low_stock' : 'available')" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        <section class="mt-5 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <h2 class="text-lg font-bold text-slate-900">Stock adjustment history</h2>
            <p class="mt-1 text-sm font-medium text-slate-500">Non-sales stock changes, including adjustments to archived products. Browse pages for the complete history.</p>

            @if ($adjustments->isEmpty())
                <x-empty-state>{{ $adjustments->total() === 0 ? 'No non-sales stock adjustments recorded yet.' : 'No adjustments on this page.' }}</x-empty-state>
            @else
                {{-- Phones, tablets and small laptops: one line per adjustment. --}}
                <ul class="mt-3 divide-y divide-rose-100 xl:hidden" aria-label="Stock adjustment history">
                    @foreach ($adjustments as $adjustment)
                        @php($isIncrease = $adjustment->direction === 'increase')
                        <x-list-row>
                            {{ $adjustment->product?->product_name ?? 'Unknown product' }}
                            <x-slot:subtitle>{{ $adjustment->created_at->setTimezone('Asia/Manila')->format('M d, g:i A') }} · {{ $adjustment->reason }} · {{ $adjustment->adjustedBy?->name ?? 'Unknown owner' }}</x-slot:subtitle>
                            <x-slot:aside>
                                <span class="text-sm font-extrabold tabular-nums {{ $isIncrease ? 'text-emerald-700' : 'text-rose-700' }}">{{ $isIncrease ? '+' : '-' }}{{ $adjustment->quantity }}</span>
                                <span class="text-[11px] font-semibold tabular-nums text-slate-500">{{ $adjustment->quantity_before }} → {{ $adjustment->quantity_after }}</span>
                            </x-slot:aside>
                        </x-list-row>
                    @endforeach
                </ul>

                <div class="relative mt-4 overflow-x-auto max-xl:hidden">
                    <table class="stack-table w-full min-w-[800px] text-left text-sm">
                        <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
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
                        <tbody class="divide-y divide-rose-200/80">
                            @foreach ($adjustments as $adjustment)
                                <tr>
                                    <td data-label="Recorded" class="whitespace-nowrap px-3 py-4 text-slate-600">{{ $adjustment->created_at->setTimezone('Asia/Manila')->format('M d, Y g:i A') }}</td>
                                    <td data-label="Product" class="px-3 py-4 font-bold text-slate-900">{{ $adjustment->product?->product_name ?? 'Unknown product' }}</td>
                                    <td data-label="Change" class="px-3 py-4 font-bold {{ $adjustment->direction === 'increase' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $adjustment->direction === 'increase' ? '+' : '-' }}{{ $adjustment->quantity }}</td>
                                    <td data-label="Before" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_before }}</td>
                                    <td data-label="After" class="px-3 py-4 text-slate-600">{{ $adjustment->quantity_after }}</td>
                                    <td data-label="Reason" class="px-3 py-4 font-medium text-slate-700">{{ $adjustment->reason }}</td>
                                    <td data-label="Owner" class="whitespace-nowrap px-3 py-4 text-slate-600">{{ $adjustment->adjustedBy?->name ?? 'Unknown owner' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="mt-6">{{ $adjustments->links() }}</div>
        </section>
    </div>
    {{-- Inside the page content, so they run again after Period, Date or paging swap the content in place. --}}
    <script>
        (function () {
            const start = function () {
                // Charts from the content that was just replaced.
                Object.values(window.Chart.instances).forEach(function (chart) {
                    if (!chart.canvas.isConnected) { chart.destroy(); }
                });

                const canvas = document.getElementById('reportSalesChart');
                // A chart kept across a Period or Date change slides to the new figures instead of being rebuilt.
                const keptSalesChart = canvas && window.Chart ? window.Chart.getChart(canvas) : null;
                const salesColors = window.maanyagReportData ? window.maanyagReportData.totals.map(function (_, index, all) {
                    return window.maanyagReportData.highlightLast && index !== all.length - 1 ? '#f8a9c5' : '#e5497f';
                }) : [];

                if (keptSalesChart) {
                    keptSalesChart.data.labels = window.maanyagReportData.labels;
                    keptSalesChart.data.datasets[0].data = window.maanyagReportData.totals;
                    keptSalesChart.data.datasets[0].backgroundColor = salesColors;
                    keptSalesChart.update();
                } else if (canvas && window.Chart && window.maanyagReportData) {
                    window.playWhenSeen(new window.Chart(canvas, {
                        type: 'bar',
                        data: {
                            labels: window.maanyagReportData.labels,
                            datasets: [{
                                label: 'Sales (PHP)',
                                data: window.maanyagReportData.totals,
                                backgroundColor: salesColors,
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
                    }));
                }

                let inventoryChart = null;
                function drawInventoryChart() {
                    const canvas = document.getElementById('reportInventoryChart');
                    const data = window.maanyagReportData && window.maanyagReportData.inventory;
                    if (inventoryChart || !canvas || !window.Chart || !data) { return; }

                    const keptInventoryChart = window.Chart.getChart(canvas);

                    if (keptInventoryChart) {
                        keptInventoryChart.data.labels = data.labels;
                        keptInventoryChart.data.datasets[0].data = data.stock;
                        keptInventoryChart.data.datasets[1].data = data.sold;
                        keptInventoryChart.update();
                        inventoryChart = keptInventoryChart;

                        return;
                    }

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

                const showReport = function (index) {
                    tabs.forEach(function (tab, position) {
                        tab.panel.classList.toggle('hidden', position !== index);
                        tab.button.setAttribute('aria-selected', String(position === index));
                        tab.button.tabIndex = position === index ? 0 : -1;
                    });
                    document.querySelectorAll('[data-report-exports]').forEach(function (group) {
                        group.classList.toggle('hidden', Number(group.dataset.reportExports) !== index);
                    });
                    window.maanyagReportTab = index;

                    if (index === 1) { drawInventoryChart(); }
                };

                // Choosing a tab plays its graph again; a new period slides the bars to the new figures instead.
                const chooseReport = function (index) {
                    const isNew = tabs[index].button.getAttribute('aria-selected') !== 'true';
                    showReport(index);
                    const chart = isNew ? window.Chart.getChart(tabs[index].panel.querySelector('canvas')) : null;

                    if (chart) { window.playWhenSeen(chart); }
                };

                tabs.forEach(function (tab, index) {
                    tab.button.addEventListener('click', function () {
                        const previous = tabs[1 - index].button.getAttribute('aria-selected') === 'true' ? tabs[1 - index].button : null;
                        chooseReport(index);
                        window.glideHighlight?.(previous, tab.button);
                    });
                    tab.button.addEventListener('keydown', function (event) {
                        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                            event.preventDefault();
                            chooseReport(1 - index);
                            tabs[1 - index].button.focus();
                        }
                    });
                });

                // Stay on the tab you were reading when the period changes.
                const showInventory = window.location.hash === '#inventory-report-panel'
                    || new URLSearchParams(window.location.search).has('adjustments_page')
                    || window.maanyagReportTab === 1;

                showReport(showInventory ? 1 : 0);

                // The period form stays on screen across swaps, so match it to the report shown (Back included) and wire it once.
                document.querySelectorAll('[data-period-switch] input[name="period"]').forEach(function (radio) {
                    radio.checked = radio.value === window.maanyagReportData.period;
                    radio.onchange = function () { radio.form.requestSubmit(); };
                });
                document.getElementById('date').value = window.maanyagReportData.date;
            };

            if (window.Chart) { start(); } else { document.addEventListener('DOMContentLoaded', start, { once: true }); }
        })();
    </script>
@endsection
