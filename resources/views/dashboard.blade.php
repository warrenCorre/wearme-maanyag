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
        $yesterdayTotal = (float) ($salesStats['last_seven_days']['totals'][5] ?? 0);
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
            'urls' => [
                route('products.index'),
                route('products.index', ['status' => 'low_stock']),
                route('products.index', ['status' => 'out_of_stock']),
            ],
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
    @endphp

    <section class="reveal spotlight glass-card border-sweep relative z-20 mb-5 flex flex-col gap-4 rounded-3xl p-4 sm:flex-row sm:items-center sm:gap-5 sm:p-5" aria-label="Maanyag daily note" data-maanyag-note>
        <div class="min-w-0 flex-1">
            {{-- The first name only: a full name drops its last word onto a second line on phones. --}}
            <p class="font-display text-lg font-extrabold tracking-tight text-slate-900 sm:text-xl">{{ $greeting }}, {{ str(auth()->user()->name)->trim()->before(' ') }}!</p>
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
                        <a class="rounded-full px-3.5 py-1.5 text-xs font-bold transition {{ $notice['tone'] }}" href="{{ $notice['href'] }}">{{ $notice['label'] }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        @php
            /*
             * Quick questions for Maanyag, ordered by what needs attention right now. Every question is
             * one the Assistant answers reliably. The most urgent one moves to the top with a reason.
             */
            $questionPool = [
                'today' => ['label' => 'What happened in the store today?', 'question' => 'What happened in the store today?'],
                'sales_month' => ['label' => 'How are sales this month?', 'question' => 'Show me sales for this month'],
                'low_stock' => ['label' => 'What is running low?', 'question' => 'List low-stock products'],
                'unpaid' => ['label' => 'How much is still unpaid?', 'question' => 'How much is still unpaid?'],
                'inventory' => ['label' => 'How is the inventory overall?', 'question' => 'Summarize inventory status'],
            ];
            $restockCount = $outOfStock + $lowOnly;
            $urgentQuestions = array_filter([
                'low_stock' => $restockCount > 0 ? $restockCount.' '.($restockCount === 1 ? 'item needs' : 'items need').' restocking' : null,
                'unpaid' => $unpaidSummary['pending_count'] > 0 ? $unpaidSummary['pending_count'].' unpaid '.($unpaidSummary['pending_count'] === 1 ? 'balance' : 'balances') : null,
                'sales_month' => $salesStats['today_count'] === 0 ? 'No sales yet today' : null,
            ]);
            $orderedKeys = array_slice(array_unique([...array_keys($urgentQuestions), 'today', 'sales_month', 'low_stock', 'unpaid', 'inventory']), 0, 4);
            $quickQuestions = array_map(fn (string $key): array => $questionPool[$key] + ['key' => $key], $orderedKeys);
            $suggestedReason = $urgentQuestions[$orderedKeys[0]] ?? null;
        @endphp
        <div class="ask-buddy relative flex shrink-0 self-end sm:self-center" data-ask-buddy data-entrance="{{ $maanyagEntrance }}">
            <button class="ask-trigger flex items-center gap-3 rounded-3xl" type="button" aria-haspopup="dialog" aria-expanded="false" aria-controls="ask-menu" data-ask-trigger>
                <span class="sr-only">Ask Maanyag a quick question</span>
                <span class="ask-bubble relative" aria-hidden="true">
                    {{-- She cycles through these while the card is idle (dashboard script below), and says "Zzz…" when she naps. --}}
                    @php
                        $askPhrases = ['Ask Maanyag!!', 'Need a hand?', "What's selling?", 'Running low?', 'Who still owes?', "I'm all ears!"];
                    @endphp
                    <span class="ask-text" data-ask-text data-phrases="{{ json_encode($askPhrases) }}">@foreach (mb_str_split('Ask Maanyag!!') as $index => $character)<span class="ask-letter {{ $character === '!' ? 'ask-bang' : '' }}" style="--c: {{ $index }}">{!! $character === ' ' ? '&nbsp;' : e($character) !!}</span>@endforeach</span>
                    <svg class="ask-shape" data-ask-shape><path class="ask-shape-shadow" /><path /></svg>
                    <svg class="ask-spark ask-spark-1" viewBox="0 0 24 24"><path d="M12 0 L14.6 9.4 L24 12 L14.6 14.6 L12 24 L9.4 14.6 L0 12 L9.4 9.4 Z" /></svg>
                    <svg class="ask-spark ask-spark-2" viewBox="0 0 24 24"><path d="M12 0 L14.6 9.4 L24 12 L14.6 14.6 L12 24 L9.4 14.6 L0 12 L9.4 9.4 Z" /></svg>
                </span>
                <span class="ask-mascot relative block h-[72px] w-[72px]" aria-hidden="true">
                    <span class="ask-ground"></span>
                    <span class="ask-dust" style="--dx: -1; --dy: -0.2"></span>
                    <span class="ask-dust" style="--dx: -0.55; --dy: -0.9"></span>
                    <span class="ask-dust" style="--dx: 1; --dy: -0.3"></span>
                    <span class="ask-dust" style="--dx: 0.6; --dy: -1"></span>
                    <span class="ask-jump-x ask-layer">
                        <span class="ask-jump-y ask-layer">
                            <span class="ask-spin ask-layer">
                                <span class="ask-squash ask-layer">
                                    <span class="ask-lean ask-layer relative h-[72px] w-[72px]">
                                        <x-maanyag-avatar class="ask-face ask-face-rest" mood="idle" size="72" />
                                        <x-maanyag-avatar class="ask-face ask-face-air" mood="happy" size="72" />
                                        <x-maanyag-avatar class="ask-face ask-face-wave" mood="waving" size="72" />
                                        <x-maanyag-avatar class="ask-face ask-face-talk" mood="talking" size="72" />
                                        <x-maanyag-avatar class="ask-face ask-face-sleep" mood="sleeping" size="72" />
                                    </span>
                                </span>
                            </span>
                        </span>
                    </span>
                </span>
            </button>

            <div class="ask-menu" id="ask-menu" role="dialog" aria-labelledby="ask-menu-title" hidden data-ask-menu>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-display text-sm font-extrabold text-slate-900" id="ask-menu-title">What should I check?</p>
                        <p class="mt-0.5 text-xs font-medium text-slate-500">Pick one and I'll answer right away.</p>
                    </div>
                    <button class="-mr-1 -mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-400 transition-colors hover:bg-rose-50 hover:text-rose-700" type="button" aria-label="Close quick questions" data-ask-close>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                    </button>
                </div>

                <ul class="mt-3 space-y-1.5">
                    @foreach ($quickQuestions as $index => $quickQuestion)
                        @php($isSuggested = $index === 0 && $suggestedReason !== null)
                        <li class="ask-menu-item" style="--c: {{ $index }}">
                            <a class="flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-sm font-semibold transition-colors {{ $isSuggested ? 'border-rose-300 bg-rose-50 text-rose-800 hover:border-rose-400 hover:bg-rose-100' : 'border-rose-100 bg-rose-50/60 text-slate-700 hover:border-rose-300 hover:bg-rose-50 hover:text-rose-800' }}" href="{{ route('assistant.index', ['draft' => $quickQuestion['question'], 'ask' => 1]) }}" @if ($isSuggested) data-ask-suggested @endif>
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-rose-500" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1">
                                    {{ $quickQuestion['label'] }}
                                    @if ($isSuggested)
                                        <span class="mt-0.5 block text-xs font-medium text-rose-600">Suggested · {{ $suggestedReason }}</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <form class="ask-menu-item mt-3 flex items-center gap-2 rounded-full border border-rose-200 bg-surface p-1 pl-4 transition-colors focus-within:border-rose-400" style="--c: {{ count($quickQuestions) }}" method="GET" action="{{ route('assistant.index') }}">
                    <input type="hidden" name="ask" value="1">
                    <label class="sr-only" for="ask-menu-input">Ask your own question</label>
                    <input class="min-w-0 flex-1 bg-transparent py-1.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none" id="ask-menu-input" name="draft" type="text" maxlength="500" placeholder="Or type your own..." required autocomplete="off">
                    <button class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white transition-colors hover:bg-rose-700 dark:hover:bg-rose-500" type="submit" aria-label="Ask">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                    </button>
                </form>

                <a class="ask-menu-item mt-3 block text-center text-xs font-bold text-rose-700 hover:underline" style="--c: {{ count($quickQuestions) + 1 }}" href="{{ route('assistant.index') }}">Open the full chat</a>
            </div>
        </div>
        <script>
            /**
             * Draws the speech bubble and its point as one outline sized to the bubble, so the
             * point grows out of the rounded end smoothly. Without it the CSS border shows instead.
             */
            (function () {
                var bubble = document.querySelector('.ask-bubble');
                var shape = bubble && bubble.querySelector('[data-ask-shape]');

                if (!shape) {
                    return;
                }

                function drawBubble() {
                    var w = bubble.offsetWidth;
                    var h = bubble.offsetHeight;
                    var r = Math.min(16, (h - 12) / 2);
                    var top = 1 + r;
                    var bottom = h - 1 - r;
                    var mid = h / 2;
                    var e = w - 1;

                    shape.setAttribute('width', w + 14);
                    shape.setAttribute('height', h);
                    shape.setAttribute('viewBox', '0 0 ' + (w + 14) + ' ' + h);
                    var outline = [
                        'M', 1 + r, 1, 'H', e - r, 'A', r, r, 0, 0, 1, e, top,
                        'C', e, top + 3, e + 6, mid - 0.5, e + 12, mid + 1,
                        'C', e + 6, mid + 2.5, e, bottom - 2, e, bottom,
                        'A', r, r, 0, 0, 1, e - r, h - 1, 'H', 1 + r,
                        'A', r, r, 0, 0, 1, 1, bottom, 'V', top,
                        'A', r, r, 0, 0, 1, 1 + r, 1, 'Z',
                    ].join(' ');
                    shape.querySelectorAll('path').forEach(function (path) { path.setAttribute('d', outline); });
                    bubble.classList.add('has-shape');
                }

                drawBubble();

                if (document.fonts) {
                    document.fonts.ready.then(drawBubble);
                }

                // Redraw while the bubble stretches to fit a new phrase.
                if (window.ResizeObserver) {
                    new ResizeObserver(drawBubble).observe(bubble);
                }
            })();

            (function () {
                var buddy = document.querySelector('[data-ask-buddy]');

                if (!buddy || window.prefersReducedMotion()) {
                    return;
                }

                if (buddy.dataset.entrance !== 'full') {
                    buddy.classList.add('is-greeting');

                    return;
                }

                var card = buddy.closest('[data-maanyag-note]').getBoundingClientRect();
                var mascot = buddy.querySelector('.ask-mascot').getBoundingClientRect();

                buddy.style.setProperty('--sx', Math.round(card.right - mascot.right + 12) + 'px');
                /* The bag's feet sit 17/120 of the avatar's height above its bottom edge; land those on the card's top edge. */
                var feetGap = mascot.height * (17 / 120);

                buddy.style.setProperty('--sy', Math.round(card.top - mascot.bottom + feetGap + 1) + 'px');
                buddy.classList.add('is-entering');
            })();
        </script>
    </section>

    <section class="grid gap-5 xl:grid-cols-12">
        <div class="reveal hero-sheen relative min-w-0 overflow-hidden rounded-3xl bg-gradient-to-br from-rose-700 via-rose-600 to-rose-400 p-6 text-white shadow-pop xl:col-span-4 dark:from-berry-900 dark:via-berry-800 dark:to-berry-700" style="--i: 0">
            <a class="card-link absolute inset-0 z-10 rounded-3xl focus-visible:outline-offset-[-2px]" href="{{ route('sales') }}" aria-label="Open Sales Transactions"></a>
            <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-10 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></div>

            <div class="relative flex h-full flex-col">
                <div class="flex items-center gap-2 text-sm font-semibold text-rose-100 dark:text-rose-950">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/20"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg></span>
                    <h2 class="font-display text-base font-bold text-white">Sales Summary</h2>
                </div>

                <p class="mt-6 text-sm font-medium text-rose-100 dark:text-rose-950">Today's Sales · Philippine time</p>
                <p class="mt-1 font-display text-4xl font-extrabold tabular-nums tracking-tight sm:text-5xl">{{ Number::currency($salesStats['today_total'], 'PHP') }}</p>
                <p class="mt-2 text-sm text-rose-100 dark:text-rose-950">{{ $salesStats['today_count'] }} {{ $salesStats['today_count'] === 1 ? 'transaction' : 'transactions' }} today · Yesterday {{ Number::currency($yesterdayTotal, 'PHP') }}</p>

                <dl class="mt-auto grid grid-cols-2 gap-3 pt-8">
                    <div class="rounded-2xl bg-white/15 p-4">
                        <dt class="text-xs font-medium text-rose-100 dark:text-rose-950">This Week</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums">{{ Number::currency($weekStats['total'], 'PHP') }}</dd>
                    </div>
                    <div class="rounded-2xl bg-white/15 p-4">
                        <dt class="text-xs font-medium text-rose-100 dark:text-rose-950">Total Transactions (this week)</dt>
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
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white dark:from-berry-800 dark:to-berry-700"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/></svg></span>
                <h2 class="font-display text-base font-bold">Inventory Status</h2>
            </div>

            <div class="mt-5 flex items-center gap-5">
                <div class="relative z-20 h-32 w-32 shrink-0">
                    <canvas id="stockHealthChart" aria-label="Stock health: {{ $healthy }} healthy, {{ $lowOnly }} low, {{ $outOfStock }} out of stock" role="img"></canvas>
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                        <span class="font-display text-2xl font-extrabold tabular-nums transition-colors duration-200" data-donut-value>{{ number_format($inventoryStats['product_count']) }}</span>
                        <span class="text-[11px] font-medium text-slate-500" data-donut-label>Total Products</span>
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
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white dark:from-berry-800 dark:to-berry-700"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8L3 12Z"/><circle cx="7.5" cy="8.5" r="1"/></svg></span>
                <h2 class="font-display text-base font-bold">Products</h2>
            </div>

            <dl class="mt-5 space-y-3">
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-rose-50 px-4 py-3">
                    <dt class="text-sm font-medium text-slate-600">New Arrivals <span class="text-xs text-slate-500">(last 30 days)</span></dt>
                    <dd class="font-display text-2xl font-extrabold tabular-nums text-rose-700">{{ $productStats['new_arrivals'] }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3">
                    <dt class="text-sm font-medium text-slate-600">In stock</dt>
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
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-rose-400 text-white dark:from-berry-800 dark:to-berry-700"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <h2 class="font-display text-base font-bold">Unpaid Transactions</h2>
            </div>

            <div class="mt-5 flex flex-wrap items-end justify-between gap-3">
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
                <a class="group inline-flex shrink-0 items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-3.5 py-1.5 text-sm font-semibold text-rose-700 transition hover:border-rose-300 hover:bg-rose-100" href="{{ route('products.index', ['status' => 'needs_restock']) }}">View all</a>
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
                                <span class="shrink-0 rounded-full {{ $product->quantity <= 0 ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }} px-3 py-1 text-xs font-bold">{{ $product->quantity <= 0 ? 'Out of stock' : $product->quantity.' left' }}</span>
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
                const trigger = buddy.querySelector('[data-ask-trigger]');
                const menu = buddy.querySelector('[data-ask-menu]');
                const letters = () => buddy.querySelectorAll('.ask-letter');
                const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

                buddy.addEventListener('animationend', (event) => {
                    if (['ask-face-wave', 'ask-greet-wave'].includes(event.animationName)) {
                        buddy.classList.remove('is-entering', 'is-greeting');
                    }

                    if (event.animationName === 'ask-ripple' && event.target === [...letters()].pop()) {
                        buddy.classList.remove('is-rippling');
                    }

                    if (event.animationName === 'ask-hop' && event.target.classList.contains('ask-lean')) {
                        buddy.classList.remove('is-hopping');
                    }

                    if (event.animationName === 'ask-menu-out' && event.target === menu) {
                        menu.hidden = true;
                        menu.classList.remove('is-closing');
                    }
                });

                const restart = (className) => {
                    buddy.classList.remove(className);
                    void buddy.offsetWidth;
                    buddy.classList.add(className);
                };

                trigger.addEventListener('pointerenter', () => {
                    if (!buddy.classList.contains('is-entering') && !buddy.classList.contains('is-rippling')) {
                        buddy.classList.add('is-rippling');
                    }
                });

                const isOpen = () => trigger.getAttribute('aria-expanded') === 'true';

                /*
                 * Every few seconds the bubble says something new: the old letters flip away while she talks,
                 * the bubble stretches to fit, and the new letters bounce in. It waits while she is busy,
                 * hovered, focused or asleep, and never runs with fewer animations.
                 */
                const bubble = buddy.querySelector('.ask-bubble');
                const askText = buddy.querySelector('[data-ask-text]');
                const phrases = JSON.parse(askText.dataset.phrases);
                const animated = !window.prefersReducedMotion();
                let phraseIndex = 0;
                let swapping = false;
                let queued = null;
                let swapTimer = 0;

                /*
                 * She keeps still while the page scrolls or while she is out of view, so a phone has the whole frame for
                 * the scrolling itself. A phrase that was changing is simply finished.
                 */
                let isScrolling = false;
                let isInView = true;
                let scrollTimer = 0;
                const syncStill = () => buddy.classList.toggle('is-still', isScrolling || !isInView);

                window.addEventListener('scroll', () => {
                    if (!isScrolling) {
                        isScrolling = true;
                        finishSwap();
                        syncStill();
                    }

                    window.clearTimeout(scrollTimer);
                    scrollTimer = window.setTimeout(() => {
                        isScrolling = false;
                        syncStill();
                    }, 180);
                }, { passive: true });

                new IntersectionObserver(([entry]) => {
                    isInView = entry.isIntersecting;
                    syncStill();
                }).observe(buddy);

                const lettersFor = (phrase) => Array.from(phrase).map((character, index) => {
                    const letter = document.createElement('span');
                    letter.className = '!?'.includes(character) ? 'ask-letter ask-bang' : 'ask-letter';
                    letter.style.setProperty('--c', index);
                    letter.textContent = character === ' ' ? '\u00a0' : character;

                    return letter;
                });

                let nextPhrase = '';

                const finishSwap = () => {
                    if (!swapping) {
                        return;
                    }

                    window.clearTimeout(swapTimer);
                    askText.replaceChildren(...lettersFor(queued ?? nextPhrase));
                    bubble.style.width = '';
                    buddy.classList.remove('is-swapping', 'is-swapped', 'is-rippling');
                    swapping = false;
                    queued = null;
                };

                const say = (phrase) => {
                    if (!animated) {
                        return;
                    }

                    // Falling asleep or waking mid-change: say it as soon as the current change ends.
                    if (swapping) {
                        queued = phrase;

                        return;
                    }

                    if (askText.textContent.replace(/\u00a0/g, ' ') === phrase) {
                        return;
                    }

                    if (isScrolling || !isInView) {
                        askText.replaceChildren(...lettersFor(phrase));

                        return;
                    }

                    swapping = true;
                    nextPhrase = phrase;
                    const outTime = 240 + letters().length * 18;
                    buddy.classList.add('is-swapping');

                    swapTimer = window.setTimeout(() => {
                        const from = bubble.offsetWidth;
                        askText.replaceChildren(...lettersFor(phrase));
                        const to = bubble.offsetWidth;

                        bubble.style.width = from + 'px';
                        void bubble.offsetWidth;
                        bubble.style.width = to + 'px';
                        buddy.classList.replace('is-swapping', 'is-swapped');

                        swapTimer = window.setTimeout(() => {
                            bubble.style.width = '';
                            buddy.classList.remove('is-swapped', 'is-rippling');
                            swapping = false;

                            if (queued) {
                                const next = queued;
                                queued = null;
                                say(next);
                            }
                        }, 560 + phrase.length * 28);
                    }, outTime);
                };

                window.setInterval(() => {
                    const paused = document.hidden || isOpen() || swapping || isScrolling || !isInView
                        || trigger.matches(':hover') || buddy.contains(document.activeElement)
                        || ['is-entering', 'is-greeting', 'is-sleeping'].some((state) => buddy.classList.contains(state));

                    if (!paused) {
                        phraseIndex = (phraseIndex + 1) % phrases.length;
                        say(phrases[phraseIndex]);
                    }
                }, 3600);

                /* She naps after 30 seconds without activity on the card, and wakes with a hop on the next. */
                const noteCard = buddy.closest('[data-maanyag-note]');
                const napAfter = 30000;
                let lastActive = performance.now();

                const wakeUp = () => {
                    lastActive = performance.now();

                    if (buddy.classList.contains('is-sleeping')) {
                        buddy.classList.remove('is-sleeping');
                        restart('is-hopping');
                        phraseIndex = 0;
                        say(phrases[0]);
                    }
                };

                ['pointermove', 'pointerdown', 'click', 'keydown', 'focusin'].forEach((type) => {
                    noteCard.addEventListener(type, (event) => {
                        // A finger on the card is usually the start of a scroll; only a finished tap wakes her.
                        if (!type.startsWith('pointer') || event.pointerType !== 'touch') {
                            wakeUp();
                        }
                    }, { passive: true });
                });

                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) {
                        lastActive = performance.now();
                    }
                });

                window.setInterval(() => {
                    const busy = document.hidden || isOpen()
                        || buddy.classList.contains('is-entering') || buddy.classList.contains('is-greeting');

                    if (busy) {
                        lastActive = performance.now();

                        return;
                    }

                    if (performance.now() - lastActive >= napAfter && !buddy.classList.contains('is-sleeping')) {
                        buddy.classList.add('is-sleeping');
                        say('Zzz…');
                    }
                }, 1000);

                const openMenu = () => {
                    menu.classList.remove('is-closing');
                    menu.hidden = false;
                    trigger.setAttribute('aria-expanded', 'true');
                    buddy.classList.add('is-open');
                    buddy.classList.remove('is-entering', 'is-greeting');
                    restart('is-hopping');
                    menu.querySelector('a, input')?.focus({ preventScroll: true });
                };

                const closeMenu = (returnFocus = false) => {
                    if (!isOpen()) {
                        return;
                    }

                    trigger.setAttribute('aria-expanded', 'false');
                    buddy.classList.remove('is-open');

                    if (window.prefersReducedMotion()) {
                        menu.hidden = true;
                    } else {
                        menu.classList.add('is-closing');
                    }

                    if (returnFocus) {
                        trigger.focus({ preventScroll: true });
                    }
                };

                trigger.addEventListener('click', () => (isOpen() ? closeMenu() : openMenu()));
                menu.querySelector('[data-ask-close]').addEventListener('click', () => closeMenu(true));

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && isOpen()) {
                        closeMenu(true);
                    }
                });

                document.addEventListener('pointerdown', (event) => {
                    if (isOpen() && !buddy.contains(event.target)) {
                        closeMenu();
                    }
                });

                buddy.addEventListener('focusout', (event) => {
                    if (isOpen() && event.relatedTarget && !buddy.contains(event.relatedTarget)) {
                        closeMenu();
                    }
                });

                if (finePointer) {
                    const note = buddy.closest('[data-maanyag-note]');
                    const mascot = buddy.querySelector('.ask-mascot');
                    const clamp = (value) => Math.max(-1, Math.min(1, value));
                    let lookFrame = 0;

                    const lookAt = (clientX, clientY) => {
                        cancelAnimationFrame(lookFrame);
                        lookFrame = requestAnimationFrame(() => {
                            const box = mascot.getBoundingClientRect();
                            const lookX = clamp((clientX - (box.left + box.width / 2)) / 160);
                            const lookY = clamp((clientY - (box.top + box.height / 2)) / 70);
                            buddy.style.setProperty('--look-x', (lookX * 5).toFixed(2));
                            buddy.style.setProperty('--look-y', (lookY * 4).toFixed(2));
                        });
                    };

                    note.addEventListener('pointermove', (event) => lookAt(event.clientX, event.clientY));
                    menu.addEventListener('pointermove', (event) => lookAt(event.clientX, event.clientY));

                    note.addEventListener('pointerleave', (event) => {
                        if (menu.contains(event.relatedTarget)) {
                            return;
                        }

                        cancelAnimationFrame(lookFrame);
                        buddy.style.setProperty('--look-x', '0');
                        buddy.style.setProperty('--look-y', '0');
                    });
                }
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

            const reduceMotion = window.prefersReducedMotion();
            window.Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui, sans-serif';
            window.Chart.defaults.color = document.documentElement.dataset.scheme === 'dark' ? window.themeColor('--color-slate-500') : '#86707e';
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

                window.playWhenSeen(new window.Chart(trend, {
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
                            pointBackgroundColor: window.themeColor('--color-surface'),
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
                                grid: { color: window.themeColor('--color-slate-100') },
                                ticks: { maxTicksLimit: 5, callback: (value) => '₱' + Number(value).toLocaleString('en-PH') },
                            },
                        },
                    },
                }));
            }

            const stock = document.getElementById('stockHealthChart');

            if (stock && window.maanyagStockHealth) {
                const { healthy, low, out, urls } = window.maanyagStockHealth;
                const hasData = healthy + low + out > 0;
                const centerValue = stock.parentElement.querySelector('[data-donut-value]');
                const centerLabel = stock.parentElement.querySelector('[data-donut-label]');
                const totalText = centerValue.textContent;
                const totalLabel = centerLabel.textContent;
                const sliceColors = ['#cc2a64', '#c4577f', '#66525f'];

                const showSlice = (index) => {
                    centerValue.textContent = index === null ? totalText : [healthy, low, out][index];
                    centerValue.style.color = index === null ? '' : sliceColors[index];
                    centerLabel.textContent = index === null ? totalLabel : ['Healthy', 'Low Stock', 'Out of Stock'][index];
                };

                stock.addEventListener('pointerleave', () => showSlice(null));

                window.playWhenSeen(new window.Chart(stock, {
                    type: 'doughnut',
                    data: {
                        labels: ['Healthy', 'Low Stock', 'Out of Stock'],
                        datasets: [{
                            data: hasData ? [healthy, low, out] : [1],
                            backgroundColor: hasData ? ['#cc2a64', '#f8a9c5', '#66525f'] : [window.themeColor('--color-slate-100')],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '74%',
                        animation: reduceMotion ? false : { animateRotate: true, animateScale: false, duration: 900, delay: 300 },
                        onHover: (event, elements) => {
                            const hovered = hasData && elements.length ? elements[0].index : null;

                            event.native.target.style.cursor = hovered === null ? 'default' : 'pointer';
                            showSlice(hovered);
                        },
                        onClick: (event, elements) => {
                            if (hasData && elements.length) {
                                window.location.href = urls[elements[0].index];
                            }
                        },
                        plugins: { legend: { display: false }, tooltip: { enabled: false } },
                    },
                }));
            }
        });
    </script>
@endpush
