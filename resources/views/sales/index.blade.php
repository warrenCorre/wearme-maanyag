@extends('layouts.app')

@section('title', 'Sales Transactions - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Sales Transactions')
@section('page_description', 'Record and review walk-in and manually entered online sales.')

@section('header_actions')
    <a class="rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 hover:shadow-lift" href="{{ route('sales.create') }}">New Sale +</a>
@endsection

@section('content')
    @php($isOwner = auth()->user()->role === 'store_owner')

    <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-stat-card label="Today" compact :value="'₱'.number_format($todayTotal, 2)" icon="peso" :index="0" />
        <x-stat-card label="This week" compact :value="'₱'.number_format($weekTotal, 2)" icon="calendar" :index="1" />
        <x-stat-card label="Transactions (shown)" compact :value="number_format($filteredCount)" icon="receipt" tone="alert" :index="2" />
        <x-stat-card label="Avg. sale (shown)" compact :value="'₱'.number_format($averageSale, 2)" icon="activity" :index="3" />
    </section>

    <section class="mt-6 rounded-3xl border border-rose-100 bg-white p-5 shadow-card sm:p-6">
        <div>
            <p class="text-sm font-bold text-rose-600">Transaction history</p>
            <h2 class="mt-1 text-xl font-bold">Sales</h2>
        </div>

        @php($pillBase = 'rounded-full border border-rose-200 px-4 py-1.5 text-sm font-bold transition')
        @php($pillOn = 'bg-rose-600 text-white')
        @php($pillOff = 'bg-white text-slate-800 hover:bg-slate-100')
        <form method="GET" action="{{ route('sales') }}" class="mt-4 space-y-3">
            @if ($activeRange === 'custom')
                <input type="hidden" name="range" value="custom">
            @else
                <input type="hidden" name="range" value="{{ $activeRange }}">
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <a class="{{ $pillBase }} {{ $activeRange === 'all' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'today' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'today']) }}">Today</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'week' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'week']) }}">This Week</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'month' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'month']) }}">This Month</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'custom' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'custom']) }}">Custom Range</a>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search receipt, cashier or item..." label="Search sales" />
            </div>
            @if ($activeRange === 'custom')
                <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-700">
                    <label for="filter_from">From</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    <label for="filter_to">To</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    <button class="rounded-lg border border-rose-600 bg-rose-600 px-3 py-1.5 text-xs font-bold text-white" type="submit">Apply</button>
                </div>
            @endif
            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">{{ $filterErrors->first() }} Showing unfiltered results.</p>
            @endif
        </form>

        @if ($transactions->isEmpty())
            @if ($activeRange === 'all' && empty($filters['q']))
                <x-empty-state mood="waving" title="No sales yet">
                    No sales have been recorded yet. Create the first sale to begin the transaction history.
                    <x-slot:actions><a class="rounded-full border border-rose-600 bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700" href="{{ route('sales.create') }}">Record a sale</a></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No sales match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-white px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('sales') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            <div class="mt-6 overflow-x-auto">
                <table class="stack-table w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-bold uppercase tracking-wider text-rose-800/70">
                        <tr>
                            <th class="px-3 py-3">Transaction No.</th>
                            <th class="px-3 py-3">Date / Time</th>
                            <th class="px-3 py-3">Items</th>
                            <th class="px-3 py-3">Recorded By</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Sale Type</th>
                            <th class="px-3 py-3">Status</th>
                            @if ($isOwner)
                                <th class="px-3 py-3">Receipt</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($transactions as $transaction)
                            <tr class="transition hover:bg-rose-50/40">
                                <td data-label="Transaction No." class="px-3 py-4 font-bold text-slate-900">{{ $transaction->transaction_no }}</td>
                                <td data-label="Date / Time" class="px-3 py-4 text-slate-600">{{ $transaction->transaction_date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') }}</td>
                                <td data-label="Items" class="px-3 py-4 font-bold text-slate-700">{{ $transaction->items->sum('quantity') }}</td>
                                <td data-label="Recorded By" class="px-3 py-4 text-slate-600">{{ $transaction->user->name }}</td>
                                <td data-label="Total" class="px-3 py-4 font-bold text-slate-700">₱{{ number_format((float) $transaction->total_amount, 2) }}</td>
                                <td data-label="Sale Type" class="px-3 py-4 text-slate-600">
                                    {{ $transaction->sale_type === 'walk_in' ? 'Walk-In' : 'Online' }}
                                    @if ($transaction->online_platform)
                                        <span class="block text-xs font-medium text-slate-400">{{ $transaction->online_platform }}</span>
                                    @endif
                                </td>
                                <td data-label="Status" class="px-3 py-4">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $transaction->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ ucfirst(str_replace('_', ' ', $transaction->payment_status)) }}</span>
                                </td>
                                @if ($isOwner)
                                    <td data-label="Receipt" class="px-3 py-4">
                                        @if ($transaction->payment_status === 'paid')
                                            <div class="flex flex-wrap gap-2">
                                                <button class="rounded-full border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" data-receipt-open="{{ $transaction->id }}" type="button">Print</button>
                                                <a class="rounded-full border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" href="{{ route('receipts.download', $transaction) }}">Download</a>
                                            </div>
                                            <template id="receipt-template-{{ $transaction->id }}">
                                                @include('receipts.partials.document', ['transaction' => $transaction])
                                            </template>
                                        @else
                                            <span class="text-xs font-bold text-slate-400">Available after settlement</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $transactions->links() }}</div>
        @endif
    </section>

    @if ($isOwner && $transactions->isNotEmpty())
        <dialog class="m-auto w-full max-w-xl overflow-visible border-0 bg-transparent p-0 backdrop:bg-slate-950/70" data-receipt-modal aria-labelledby="receipt-modal-title">
            <div class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl border border-rose-200 bg-white p-5 shadow-lift sm:p-6">
                <div class="flex items-start justify-between gap-4 border-b border-rose-100 pb-4">
                    <div>
                        <p class="text-sm font-bold text-rose-600">Receipt preview</p>
                        <h2 class="mt-1 text-xl font-bold" id="receipt-modal-title">Sales Receipt</h2>
                    </div>
                    <button class="rounded-full border border-rose-200 px-3 py-1.5 text-sm font-bold transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" data-receipt-close type="button" aria-label="Close receipt preview">Close</button>
                </div>
                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-5" data-receipt-modal-content></div>
                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <button class="rounded-full border border-rose-600 bg-rose-600 px-5 py-2.5 text-sm font-bold text-white shadow-card transition hover:bg-rose-700 hover:shadow-lift" data-receipt-print type="button">Print Receipt</button>
                    <a class="rounded-full border border-rose-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700" data-receipt-download href="#">Download Receipt</a>
                </div>
            </div>
        </dialog>

        <script>
            const receiptModal = document.querySelector('[data-receipt-modal]');
            const receiptModalContent = receiptModal?.querySelector('[data-receipt-modal-content]');
            const receiptDownload = receiptModal?.querySelector('[data-receipt-download]');

            function closeReceiptModal() {
                if (receiptModal?.open) {
                    receiptModal.close();
                }
            }

            document.querySelectorAll('[data-receipt-open]').forEach((button) => {
                button.addEventListener('click', () => {
                    const template = document.getElementById(`receipt-template-${button.dataset.receiptOpen}`);
                    receiptModalContent.replaceChildren(template.content.cloneNode(true));
                    receiptDownload.href = button.closest('td').querySelector('a').href;
                    receiptModal.showModal();
                });
            });

            receiptModal?.querySelector('[data-receipt-close]')?.addEventListener('click', closeReceiptModal);
            receiptModal?.addEventListener('click', (event) => {
                if (event.target === receiptModal) closeReceiptModal();
            });
            receiptModal?.querySelector('[data-receipt-print]')?.addEventListener('click', () => window.print());
        </script>
    @endif
@endsection
