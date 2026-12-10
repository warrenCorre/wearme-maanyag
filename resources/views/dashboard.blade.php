@extends('layouts.app')

@section('title', 'Dashboard - Wear Me Maanyag')
@section('page_title', 'Dashboard')
@section('page_description', 'A live overview of daily sales, inventory health, and outstanding balances.')

@push('backdrop')
    <div class="dashboard-watermark pointer-events-none fixed -right-24 -top-28 -z-10 hidden h-[40rem] w-[40rem] select-none lg:block" aria-hidden="true">
        <img class="h-full w-full rounded-full" src="{{ asset('images/wear-me-maanyag-logo.webp') }}" alt="" width="576" height="576" decoding="async">
    </div>
@endpush

@section('content')
    @php
        $outOfStock = $productStats['out_of_stock'];
        $lowOnly = max(0, $lowStockCount - $outOfStock);
        $healthy = max(0, $inventoryStats['product_count'] - $lowStockCount);
        $sevenDayTotal = array_sum($salesStats['last_seven_days']['totals']);
    @endphp

    <script>
        window.maanyagChartData = {!! Js::from([
            'labels' => $salesStats['last_seven_days']['labels'],
            'totals' => $salesStats['last_seven_days']['totals'],
        ]) !!};
        window.maanyagStockHealth = {!! Js::from([
            'healthy' => $healthy,
            'low' => $lowOnly,
            'out' => $outOfStock,
        ]) !!};
    </script>

    @php
        $hour = now('Asia/Manila')->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $notices = array_values(array_filter([
            $outOfStock > 0 ? ['label' => $outOfStock.' out of stock', 'href' => route('products.index', ['status' => 'out_of_stock']), 'tone' => 'bg-rose-600 text-white'] : null,
            $lowOnly > 0 ? ['label' => $lowOnly.' running low', 'href' => route('products.index', ['status' => 'low_stock']), 'tone' => 'bg-amber-100 text-amber-900 ring-1 ring-amber-200'] : null,
            $unpaidSummary['pending_count'] > 0 ? ['label' => $unpaidSummary['pending_count'].' unpaid '.($unpaidSummary['pending_count'] === 1 ? 'balance' : 'balances'), 'href' => route('unpaid.index'), 'tone' => 'bg-rose-50 text-rose-800 ring-1 ring-rose-200'] : null,
        ]));
        $maanyagMood = $outOfStock > 0 ? 'concerned' : 'idle';
    @endphp

    <section class="reveal spotlight glass-card border-sweep mb-5 flex flex-col gap-4 rounded-3xl p-4 sm:flex-row sm:items-center sm:gap-5 sm:p-5" aria-label="Maanyag daily note" data-maanyag-note>
        <div class="min-w-0 flex-1">
            <p class="font-display text-lg font-extrabold tracking-tight text-slate-900 sm:text-xl">{{ $greeting }}, {{ auth()->user()->name }}!</p>
            <p class="mt-1 text-sm font-medium text-slate-500">
                @if ($notices === [])
                    Maanyag here. Stock and balances look healthy right now.
                @else
                    Maanyag here. A few things could use your attention:
                @endif
            </p>
            @if ($notices !== [])
                <div class="stagger-in mt-3 flex flex-wrap gap-2">
                    @foreach ($notices as $notice)
                        <a class="rounded-full px-3.5 py-1.5 text-xs font-bold transition hover:-translate-y-0.5 hover:shadow-card {{ $notice['tone'] }}" href="{{ $notice['href'] }}">{{ $notice['label'] }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <a class="ask-buddy flex shrink-0 items-center gap-3 self-end rounded-3xl sm:self-center" href="{{ route('assistant.index') }}" aria-label="Ask Maanyag" data-ask-buddy>
            <span class="ask-bubble relative whitespace-nowrap rounded-2xl bg-rose-600 px-4 py-2.5 font-display text-sm font-extrabold text-white shadow-pop" aria-hidden="true">
                <span class="ask-text">@foreach (mb_str_split('Ask Maanyag!!') as $index => $character)<span class="ask-letter {{ $character === '!' ? 'ask-bang' : '' }}" style="--c: {{ $index }}">{!! $character === ' ' ? '&nbsp;' : e($character) !!}</span>@endforeach</span>
                <span class="absolute -right-1.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 rotate-45 rounded-[3px] bg-rose-600"></span>
            </span>
            <span class="ask-mascot relative block h-[72px] w-[72px]" aria-hidden="true">
                <span class="ask-ground"></span>
                <span class="ask-dust" style="--dx: -1"></span>
                <span class="ask-dust" style="--dx: 1"></span>
                <span class="ask-dust" style="--dx: 0.4; --dy: -1"></span>
                <span class="ask-jump-x ask-layer">
                    <span class="ask-jump-y ask-layer">
                        <span class="ask-spin ask-layer">
                            <span class="ask-squash ask-layer">
                                <span class="ask-lean ask-layer relative h-[72px] w-[72px]">
                                    <x-maanyag-avatar class="ask-face-rest" :mood="$maanyagMood" size="72" />
                                    <x-maanyag-avatar class="ask-face-air" mood="happy" size="72" />
                                    <x-maanyag-avatar class="ask-face-wave" mood="waving" size="72" />
                                </span>
                            </span>
                        </span>
                    </span>
                </span>
            </span>
        </a>
        <script>
            (function () {
                var buddy = document.querySelector('[data-ask-buddy]');

                if (!buddy || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    return;
                }

                var seen = false;

                try {
                    seen = window.sessionStorage.getItem('maanyag-entrance') === '1';
                    window.sessionStorage.setItem('maanyag-entrance', '1');
                } catch (error) {}

                if (seen) {
                    buddy.classList.add('is-greeting');

                    return;
                }

                var card = buddy.closest('[data-maanyag-note]').getBoundingClientRect();
                var mascot = buddy.querySelector('.ask-mascot').getBoundingClientRect();

                buddy.style.setProperty('--sx', Math.round(card.right - mascot.right + 12) + 'px');
                buddy.style.setProperty('--sy', Math.round(card.top - mascot.bottom + 4) + 'px');
                buddy.classList.add('is-entering');
            })();
        </script>
    </section>

    <section class="grid gap-5 xl:grid-cols-12">
        <div class="reveal hero-sheen relative min-w-0 overflow-hidden rounded-3xl bg-gradient-to-br from-rose-700 via-rose-600 to-rose-400 p-6 text-white shadow-pop xl:col-span-4" style="--i: 0">
            <a class="card-link absolute inset-0 z-10 rounded-3xl focus-visible:outline-offset-[-2px]" href="{{ route('sales') }}" aria-label="Open Sales Transactions"></a>
            <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-10 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></div>

            <div class="relative flex h-full flex-col">
                <div class="flex items-center gap-2 text-sm font-semibold text-rose-100">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/20"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg></span>
                    <h2 class="font-display text-base font-bold text-white">Sales Summary</h2>
                </div>

                <p class="mt-6 text-sm font-medium text-rose-100">Today's Sales · Philippine time</p>
                <p class="mt-1 font-display text-4xl font-extrabold tabular-nums tracking-tight sm:text-5xl">{{ Number::currency($salesStats['today_total'], 'PHP') }}</p>
                <p class="mt-2 text-sm text-rose-100">{{ $salesStats['today_count'] }} {{ $salesStats['today_count'] === 1 ? 'transaction' : 'transactions' }} today</p>

                <dl class="mt-auto grid grid-cols-2 gap-3 pt-8">
                    <div class="rounded-2xl bg-white/15 p-4">
                        <dt class="text-xs font-medium text-rose-100">This Week</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums">{{ Number::currency($weekStats['total'], 'PHP') }}</dd>
                    </div>
                    <div class="rounded-2xl bg-white/15 p-4">
                        <dt class="text-xs font-medium text-rose-100">Total Transactions (this week)</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums">{{ $weekStats['count'] }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6 xl:col-span-8" style="--i: 1">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-lg font-bold">Sales - Last 7 Days · Philippine time</h2>
                    <p class="mt-1 text-sm text-slate-500">Daily totals, ending today.</p>
                </div>
                <div class="rounded-2xl bg-rose-50 px-4 py-2 text-right">
                    <p class="text-xs font-medium text-slate-500">7-day total</p>
                    <p class="font-display text-lg font-bold tabular-nums text-rose-700">{{ Number::currency($sevenDayTotal, 'PHP') }}</p>
                </div>
            </div>

            @if ($sevenDayTotal > 0)
                <div class="mt-4 h-64 sm:h-72">
                    <canvas id="salesTrendChart" aria-label="Sales trend for the last seven days" role="img"></canvas>
                </div>
            @else
                <div class="mt-4 flex h-64 items-center justify-center rounded-2xl border border-dashed border-rose-200 bg-rose-50/50 px-6 text-center sm:h-72">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">No sales recorded in the last seven days.</p>
                        <p class="mt-1 text-sm text-slate-500">Record a sale and the trend will appear here.</p>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <section class="mt-5 grid gap-5 lg:grid-cols-3">
        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6" style="--i: 2">
            <a class="card-link absolute inset-0 z-10 rounded-3xl focus-visible:outline-offset-[-2px]" href="{{ route('products.index') }}" aria-label="Open Products Management"></a>
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white shadow-pop"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/></svg></span>
                <h2 class="font-display text-base font-bold">Inventory Status</h2>
            </div>

            <div class="mt-5 flex items-center gap-5">
                <div class="relative h-32 w-32 shrink-0">
                    <canvas id="stockHealthChart" aria-label="Stock health: {{ $healthy }} healthy, {{ $lowOnly }} low, {{ $outOfStock }} out of stock" role="img"></canvas>
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                        <span class="font-display text-2xl font-extrabold tabular-nums">{{ number_format($inventoryStats['product_count']) }}</span>
                        <span class="text-[11px] font-medium text-slate-500">Total Products</span>
                    </div>
                </div>
                <ul class="stagger-in min-w-0 flex-1 space-y-2 text-sm">
                    <li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2 text-slate-600"><span class="h-2.5 w-2.5 rounded-full bg-rose-600"></span>Healthy</span><span class="font-bold tabular-nums">{{ $healthy }}</span></li>
                    <li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2 text-slate-600"><span class="h-2.5 w-2.5 rounded-full bg-rose-300"></span>Low Stock</span><span class="font-bold tabular-nums {{ $lowOnly > 0 ? 'text-rose-600' : '' }}">{{ $lowOnly }}</span></li>
                    <li class="flex items-center justify-between gap-2"><span class="flex items-center gap-2 text-slate-600"><span class="h-2.5 w-2.5 rounded-full bg-slate-600"></span>Out of Stock</span><span class="font-bold tabular-nums">{{ $outOfStock }}</span></li>
                </ul>
            </div>

            <dl class="mt-5 grid grid-cols-2 gap-3 border-t border-rose-200 pt-4 text-sm">
                <div>
                    <dt class="text-xs font-medium text-slate-500">In Stock (units)</dt>
                    <dd class="mt-0.5 font-bold tabular-nums">{{ number_format($inventoryStats['total_units']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Stock Value</dt>
                    <dd class="mt-0.5 font-bold tabular-nums">{{ Number::currency($inventoryStats['stock_value'], 'PHP') }}</dd>
                </div>
            </dl>
        </div>

        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6" style="--i: 3">
            <a class="card-link absolute inset-0 z-10 rounded-3xl focus-visible:outline-offset-[-2px]" href="{{ route('products.index') }}" aria-label="Open Products Management"></a>
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white shadow-pop"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8L3 12Z"/><circle cx="7.5" cy="8.5" r="1"/></svg></span>
                <h2 class="font-display text-base font-bold">Products</h2>
            </div>

            <dl class="mt-5 space-y-3">
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-rose-50 px-4 py-3">
                    <dt class="text-sm font-medium text-slate-600">New Arrivals <span class="text-xs text-slate-500">(last 30 days)</span></dt>
                    <dd class="font-display text-2xl font-extrabold tabular-nums text-rose-700">{{ $productStats['new_arrivals'] }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3">
                    <dt class="text-sm font-medium text-slate-600">Available</dt>
                    <dd class="font-display text-2xl font-extrabold tabular-nums">{{ $productStats['available'] }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3">
                    <dt class="text-sm font-medium text-slate-600">Archived</dt>
                    <dd class="font-display text-2xl font-extrabold tabular-nums text-slate-500">{{ $productStats['archived'] }}</dd>
                </div>
            </dl>
        </div>

        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6" style="--i: 4">
            <a class="card-link absolute inset-0 z-10 rounded-3xl focus-visible:outline-offset-[-2px]" href="{{ route('unpaid.index') }}" aria-label="Open Unpaid Transactions"></a>
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white shadow-pop"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <h2 class="font-display text-base font-bold">Unpaid Transactions</h2>
            </div>

            <div class="mt-5 flex items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-medium text-slate-500">Total Unpaid</p>
                    <p class="font-display text-3xl font-extrabold tabular-nums tracking-tight {{ $unpaidSummary['pending_count'] > 0 ? 'text-rose-700' : '' }}">{{ Number::currency($unpaidSummary['outstanding_balance'], 'PHP') }}</p>
                </div>
                <div class="rounded-2xl bg-rose-50 px-4 py-2 text-center">
                    <p class="font-display text-2xl font-extrabold tabular-nums text-rose-700">{{ $unpaidSummary['pending_count'] }}</p>
                    <p class="text-xs font-medium text-slate-500">Pending</p>
                </div>
            </div>

            <dl class="mt-5 grid grid-cols-2 gap-3 border-t border-rose-200 pt-4">
                <div class="rounded-2xl bg-slate-50 px-4 py-3">
                    <dt class="text-xs font-medium text-slate-500">Online Orders</dt>
                    <dd class="mt-0.5 font-display text-xl font-extrabold tabular-nums">{{ $unpaidSummary['online_count'] }}</dd>
                </div>
                <div class="rounded-2xl bg-slate-50 px-4 py-3">
                    <dt class="text-xs font-medium text-slate-500">Walk-in Orders</dt>
                    <dd class="mt-0.5 font-display text-xl font-extrabold tabular-nums">{{ $unpaidSummary['walk_in_count'] }}</dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="mt-5 grid gap-5 lg:grid-cols-2">
        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6" style="--i: 5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-base font-bold">Low Stock Products</h2>
                    <p class="mt-1 text-sm text-slate-500">Review these products for restocking.</p>
                </div>
                <a class="group inline-flex shrink-0 items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-3.5 py-1.5 text-sm font-semibold text-rose-700 transition hover:border-rose-300 hover:bg-rose-100" href="{{ route('products.index', ['status' => 'low_stock']) }}">View all</a>
            </div>

            @if ($lowStockProducts->isEmpty())
                <p class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">All products are above their reorder level.</p>
            @else
                <ul class="stagger-in mt-4 divide-y divide-rose-200/80">
                    @foreach ($lowStockProducts as $product)
                        <li>
                            <a class="group -mx-2 flex items-center justify-between gap-3 rounded-xl px-2 py-3 transition hover:bg-rose-50" href="{{ route('products.adjustments.create', $product) }}" title="Restock {{ $product->product_name }}">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $product->product_name }}</p>
                                    <p class="text-xs text-slate-500">{{ $product->category?->category_name ?? 'Uncategorized' }}<span class="ml-1.5 hidden font-semibold text-rose-600 group-hover:inline group-focus-visible:inline">· Restock →</span></p>
                                </div>
                                <span class="shrink-0 rounded-full {{ $product->quantity <= 0 ? 'bg-slate-800 text-white' : 'bg-rose-100 text-rose-700' }} px-3 py-1 text-xs font-semibold">{{ $product->quantity <= 0 ? 'Out of stock' : $product->quantity.' left' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="reveal spotlight min-w-0 glass-card rounded-3xl p-6" style="--i: 6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-base font-bold">Recent Unpaid Records</h2>
                    <p class="mt-1 text-sm text-slate-500">Latest pending balances.</p>
                </div>
                <a class="group inline-flex shrink-0 items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-3.5 py-1.5 text-sm font-semibold text-rose-700 transition hover:border-rose-300 hover:bg-rose-100" href="{{ route('unpaid.index') }}">Manage Unpaid</a>
            </div>

            @if ($unpaidSummary['recent']->isEmpty())
                <p class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">No pending unpaid records.</p>
            @else
                <ul class="stagger-in mt-4 divide-y divide-rose-200/80">
                    @foreach ($unpaidSummary['recent'] as $unpaid)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-900">{{ $unpaid->salesTransaction->customer_name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $unpaid->salesTransaction->items->pluck('product.product_name')->filter()->join(', ') }}</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold tabular-nums text-rose-700">{{ Number::currency($unpaid->balance, 'PHP') }}</span>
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
            const buddy = document.querySelector('[data-ask-buddy]');

            if (buddy) {
                buddy.addEventListener('animationend', (event) => {
                    if (['ask-face-wave', 'ask-greet-wave'].includes(event.animationName)) {
                        buddy.classList.remove('is-entering', 'is-greeting');
                    }
                });
            }

            if (buddy && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
                const note = buddy.closest('[data-maanyag-note]');
                const mascot = buddy.querySelector('.ask-mascot');
                const clamp = (value) => Math.max(-1, Math.min(1, value));
                let lookFrame = 0;

                note.addEventListener('pointermove', (event) => {
                    cancelAnimationFrame(lookFrame);
                    lookFrame = requestAnimationFrame(() => {
                        const box = mascot.getBoundingClientRect();
                        const lookX = clamp((event.clientX - (box.left + box.width / 2)) / 160);
                        const lookY = clamp((event.clientY - (box.top + box.height / 2)) / 70);
                        buddy.style.setProperty('--look-x', (lookX * 5).toFixed(2));
                        buddy.style.setProperty('--look-y', (lookY * 4).toFixed(2));
                    });
                });

                note.addEventListener('pointerleave', () => {
                    cancelAnimationFrame(lookFrame);
                    buddy.style.setProperty('--look-x', '0');
                    buddy.style.setProperty('--look-y', '0');
                });
            }

            if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
                document.querySelectorAll('.spotlight').forEach((card) => {
                    let frame = 0;

                    card.addEventListener('pointermove', (event) => {
                        cancelAnimationFrame(frame);
                        frame = requestAnimationFrame(() => {
                            const box = card.getBoundingClientRect();
                            card.style.setProperty('--px', `${event.clientX - box.left}px`);
                            card.style.setProperty('--py', `${event.clientY - box.top}px`);
                        });
                    });
                });
            }

            if (!window.Chart) {
                return;
            }

            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui, sans-serif';
            window.Chart.defaults.color = '#86707e';
            if (reduceMotion) {
                window.Chart.defaults.animation = false;
            } else {
                window.Chart.defaults.animation.duration = 700;
                window.Chart.defaults.animation.easing = 'easeOutQuart';
            }

            const money = (value) => '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const trend = document.getElementById('salesTrendChart');

            if (trend && window.maanyagChartData) {
                const totals = window.maanyagChartData.totals;
                const lastIndex = totals.length - 1;

                new window.Chart(trend, {
                    type: 'line',
                    data: {
                        labels: window.maanyagChartData.labels,
                        datasets: [{
                            label: 'Sales',
                            data: totals,
                            borderColor: '#cc2a64',
                            borderWidth: 3,
                            cubicInterpolationMode: 'monotone',
                            tension: 0.4,
                            fill: true,
                            backgroundColor: (context) => {
                                const { ctx, chartArea } = context.chart;

                                if (!chartArea) {
                                    return 'rgba(229, 73, 127, 0.15)';
                                }

                                const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                                gradient.addColorStop(0, 'rgba(229, 73, 127, 0.32)');
                                gradient.addColorStop(1, 'rgba(229, 73, 127, 0)');

                                return gradient;
                            },
                            pointRadius: totals.map((_, index) => (index === lastIndex ? 5 : 0)),
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#cc2a64',
                            pointBorderWidth: 3,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animations: reduceMotion ? false : {
                            y: {
                                type: 'number',
                                easing: 'easeOutQuart',
                                duration: 650,
                                from: (context) => context.chart.scales.y?.getPixelForValue(0),
                                delay: (context) => (context.type === 'data' && context.mode === 'default' ? 250 + context.dataIndex * 90 : 0),
                            },
                        },
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#34252f',
                                padding: 12,
                                cornerRadius: 12,
                                displayColors: false,
                                callbacks: { label: (item) => money(item.parsed.y) },
                            },
                        },
                        scales: {
                            x: { grid: { display: false }, border: { display: false } },
                            y: {
                                beginAtZero: true,
                                border: { display: false },
                                grid: { color: '#f7eff3' },
                                ticks: { maxTicksLimit: 5, callback: (value) => '₱' + Number(value).toLocaleString('en-PH') },
                            },
                        },
                    },
                });
            }

            const stock = document.getElementById('stockHealthChart');

            if (stock && window.maanyagStockHealth) {
                const { healthy, low, out } = window.maanyagStockHealth;
                const hasData = healthy + low + out > 0;

                new window.Chart(stock, {
                    type: 'doughnut',
                    data: {
                        labels: ['Healthy', 'Low Stock', 'Out of Stock'],
                        datasets: [{
                            data: hasData ? [healthy, low, out] : [1],
                            backgroundColor: hasData ? ['#cc2a64', '#f8a9c5', '#66525f'] : ['#f7eff3'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '74%',
                        animation: reduceMotion ? false : { animateRotate: true, animateScale: false, duration: 900, delay: 300 },
                        plugins: { legend: { display: false }, tooltip: { enabled: hasData, displayColors: false } },
                    },
                });
            }
        });
    </script>
@endpush
