@extends('layouts.app')

@section('title', 'Dashboard - Wear Me Maanyag')
@section('page_title', 'Dashboard')
@section('page_description', 'A live overview of daily sales, inventory health, and outstanding balances.')

@section('content')
    <script>
        window.maanyagChartData = {!! Js::from([
            'labels' => $salesStats['last_seven_days']['labels'],
            'totals' => $salesStats['last_seven_days']['totals'],
        ]) !!};
    </script>

    <section class="grid gap-5 sm:grid-cols-2">
        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <h2 class="text-lg font-black">Sales Summary</h2>
            <p class="mt-1 text-xs font-bold uppercase tracking-wide text-rose-500">Sales</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Today's Sales · Philippine time</dt><dd class="font-black tabular-nums text-slate-900">{{ Number::currency($salesStats['today_total'], 'PHP') }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">This Week</dt><dd class="font-black tabular-nums text-slate-900">{{ Number::currency($weekStats['total'], 'PHP') }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total Transactions (this week)</dt><dd class="font-black tabular-nums text-slate-900">{{ $weekStats['count'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Transactions today</dt><dd class="font-black tabular-nums text-slate-900">{{ $salesStats['today_count'] }}</dd></div>
            </dl>
        </div>

        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <h2 class="text-lg font-black">Inventory Status</h2>
            <p class="mt-1 text-xs font-bold uppercase tracking-wide text-rose-500">Active products</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total Products</dt><dd class="font-black tabular-nums text-slate-900">{{ number_format($inventoryStats['product_count']) }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">In Stock (units)</dt><dd class="font-black tabular-nums text-slate-900">{{ number_format($inventoryStats['total_units']) }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Stock Value</dt><dd class="font-black tabular-nums text-slate-900">{{ Number::currency($inventoryStats['stock_value'], 'PHP') }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Low Stock</dt><dd class="font-black tabular-nums {{ $lowStockCount > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ $lowStockCount }}</dd></div>
            </dl>
        </div>

        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <h2 class="text-lg font-black">Products</h2>
            <p class="mt-1 text-xs font-bold uppercase tracking-wide text-rose-500">Catalog</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">New Arrivals (last 30 days)</dt><dd class="font-black tabular-nums text-slate-900">{{ $productStats['new_arrivals'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Available</dt><dd class="font-black tabular-nums text-slate-900">{{ $productStats['available'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Archived</dt><dd class="font-black tabular-nums text-slate-900">{{ $productStats['archived'] }}</dd></div>
            </dl>
        </div>

        <div class="min-w-0 rounded-2xl border-2 border-slate-900 {{ $unpaidSummary['pending_count'] > 0 ? 'bg-amber-50' : 'bg-white' }} p-6 shadow-[5px_5px_0_0_#0f172a]">
            <h2 class="text-lg font-black">Unpaid Transactions</h2>
            <p class="mt-1 text-xs font-bold uppercase tracking-wide text-rose-500">Pending balances</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Pending</dt><dd class="font-black tabular-nums text-slate-900">{{ $unpaidSummary['pending_count'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Total Unpaid</dt><dd class="font-black tabular-nums text-slate-900">{{ Number::currency($unpaidSummary['outstanding_balance'], 'PHP') }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Online Orders</dt><dd class="font-black tabular-nums text-slate-900">{{ $unpaidSummary['online_count'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-3"><dt class="font-semibold text-slate-500">Walk-in Orders</dt><dd class="font-black tabular-nums text-slate-900">{{ $unpaidSummary['walk_in_count'] }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="mt-8 grid gap-5 lg:grid-cols-2">
        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <p class="text-sm font-black uppercase tracking-wide text-rose-500">Sales - Last 7 Days · Philippine time</p>
            @if (array_sum($salesStats['last_seven_days']['totals']) > 0)
                <div class="mt-4 h-72">
                    <canvas id="salesTrendChart" aria-label="Sales trend for the last seven days" role="img"></canvas>
                </div>
            @else
                <div class="mt-4 flex h-72 items-center justify-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 px-6 text-center">
                    <p class="text-sm font-semibold text-slate-600">No sales recorded in the last seven days.</p>
                </div>
            @endif
        </div>

        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-black uppercase tracking-wide text-rose-500">Low Stock Products</p>
                    <p class="mt-1 text-sm font-medium text-slate-500">Review these products for restocking.</p>
                </div>
                <a class="rounded-xl border-2 border-slate-900 bg-slate-900 px-4 py-2 text-sm font-black text-white transition hover:bg-rose-500" href="{{ route('products.index') }}">Manage Products</a>
            </div>

            @if ($lowStockProducts->isEmpty())
                <p class="mt-6 rounded-xl border-2 border-emerald-700 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">All products are above their reorder level.</p>
            @else
                <ul class="mt-4 divide-y divide-slate-200 border-t border-slate-200">
                    @foreach ($lowStockProducts as $product)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900">{{ $product->product_name }}</p>
                                <p class="text-xs font-medium text-slate-500">{{ $product->category?->category_name ?? 'Uncategorized' }}</p>
                            </div>
                            <span class="shrink-0 rounded-xl border-2 border-rose-700 bg-rose-50 px-3 py-1 text-xs font-black text-rose-700">{{ $product->quantity }} left</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <section class="mt-8 grid gap-5 lg:grid-cols-2">
        <div class="min-w-0 rounded-2xl border-2 border-slate-900 bg-white p-6 shadow-[5px_5px_0_0_#0f172a]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-black uppercase tracking-wide text-rose-500">Recent Unpaid Records</p>
                    <p class="mt-1 text-sm font-medium text-slate-500">Latest pending balances.</p>
                </div>
                <a class="rounded-xl border-2 border-slate-900 bg-slate-900 px-4 py-2 text-sm font-black text-white transition hover:bg-rose-500" href="{{ route('unpaid.index') }}">Manage Unpaid</a>
            </div>

            @if ($unpaidSummary['recent']->isEmpty())
                <p class="mt-6 rounded-xl border-2 border-emerald-700 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">No pending unpaid records.</p>
            @else
                <ul class="mt-4 divide-y divide-slate-200 border-t border-slate-200">
                    @foreach ($unpaidSummary['recent'] as $unpaid)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900">{{ $unpaid->salesTransaction->customer_name }}</p>
                                <p class="truncate text-xs font-medium text-slate-500">{{ $unpaid->salesTransaction->items->pluck('product.product_name')->filter()->join(', ') }}</p>
                            </div>
                            <span class="shrink-0 rounded-xl border-2 border-slate-900 bg-slate-100 px-3 py-1 text-xs font-black text-slate-900">{{ Number::currency($unpaid->balance, 'PHP') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const canvas = document.getElementById('salesTrendChart');

            if (canvas && window.Chart && window.maanyagChartData) {
                new window.Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: window.maanyagChartData.labels,
                        datasets: [{
                            label: 'Sales (PHP)',
                            data: window.maanyagChartData.totals,
                            backgroundColor: '#f43f5e',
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
                        },
                    },
                });
            }
        });
    </script>
@endpush
