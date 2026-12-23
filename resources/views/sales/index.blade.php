@extends('layouts.app')

@section('title', 'Sales - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Sales')
@section('page_description', 'Record and review walk-in and manually entered online sales.')

@section('header_actions')
    <x-button variant="outline" icon="receipt" :href="route('receipts.index')">Receipts</x-button>
    <x-button icon="plus" :href="route('sales.create')">New sale</x-button>
@endsection

@section('content')
    @php($isOwner = auth()->user()->role === 'store_owner')

    {{-- Phones: the four figures as small tiles instead of tall cards. --}}
    <section class="grid grid-cols-2 gap-2 sm:hidden" aria-label="Sales summary">
        @foreach (['Today' => '₱'.number_format($todayTotal, 2), 'This week' => '₱'.number_format($weekTotal, 2), 'Sales listed' => number_format($filteredCount), 'Average sale' => '₱'.number_format($averageSale, 2)] as $tileLabel => $tileValue)
            <div class="rounded-2xl border border-rose-100 bg-surface px-3 py-2.5 shadow-card">
                <span class="block font-display text-lg font-extrabold tabular-nums text-slate-900">{{ $tileValue }}</span>
                <span class="block text-[11px] font-semibold text-slate-500">{{ $tileLabel }}</span>
            </div>
        @endforeach
    </section>

    <section class="grid grid-cols-2 gap-3 max-sm:hidden sm:gap-4 lg:grid-cols-4">
        <x-stat-card label="Today" compact :value="'₱'.number_format($todayTotal, 2)" icon="peso" :index="0" />
        <x-stat-card label="This week" compact :value="'₱'.number_format($weekTotal, 2)" icon="calendar" :index="1" />
        <x-stat-card label="Sales listed" compact :value="number_format($filteredCount)" icon="receipt" tone="alert" :index="2" />
        <x-stat-card label="Average sale" compact :value="'₱'.number_format($averageSale, 2)" icon="activity" :index="3" />
    </section>

    <section class="mt-4 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:mt-6 sm:p-6">
        <div>
            <h2 class="mt-1 text-xl font-bold">Sales</h2>
        </div>

        @php($pillBase = 'shrink-0 whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-bold transition')
        @php($pillOn = 'border-transparent bg-rose-600 text-white')
        @php($pillOff = 'border-rose-200 bg-surface text-slate-800 hover:bg-slate-100')
        <form method="GET" action="{{ route('sales') }}" class="mt-4 space-y-3">
            @if ($activeRange === 'custom')
                <input type="hidden" name="range" value="custom">
            @else
                <input type="hidden" name="range" value="{{ $activeRange }}">
            @endif
            <div class="flex flex-wrap items-center gap-2">
                <div class="max-sm:relative chip-row flex items-center gap-2 max-sm:-mx-5 max-sm:w-[calc(100%+2.5rem)] max-sm:overflow-x-auto max-sm:px-5 sm:contents">
                <a class="{{ $pillBase }} {{ $activeRange === 'all' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'today' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'today']) }}">Today</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'week' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'week']) }}">This week</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'month' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'month']) }}">This month</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'custom' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'custom']) }}">Custom range</a>
                <a class="{{ $pillBase }} {{ $activeRange === 'refunded' ? $pillOn : $pillOff }}" href="{{ route('sales', $baseQuery + ['range' => 'refunded']) }}">Refunded</a>
                </div>
                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search sales..." label="Search sales" />
            </div>
            @if ($activeRange === 'custom')
                <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-700">
                    <label for="filter_from">From</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    <label for="filter_to">To</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    <x-button type="submit" size="sm" variant="outline">Apply</x-button>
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
                    <x-slot:actions><a class="rounded-full border border-rose-600 bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700 dark:hover:bg-rose-500" href="{{ route('sales.create') }}">New sale</a></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No sales match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('sales') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            {{-- Phones, tablets and small laptops: compact rows; each opens its details and receipt. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="Sales">
                @foreach ($transactions as $transaction)
                    @php($soldAt = $transaction->transaction_date?->copy()?->setTimezone('Asia/Manila'))
                    @php($itemCount = $transaction->items->sum('quantity'))
                    @php($saleType = $transaction->sale_type === 'walk_in' ? 'Walk-in' : 'Online')
                    @php($statusTone = ['paid' => 'text-emerald-700', 'partially_paid' => 'text-blue-700', 'unpaid' => 'text-amber-800'][$transaction->displayStatus()] ?? 'text-slate-600')
                    <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)" :sheet="'sale-sheet-'.$transaction->id">
                        {{ $transaction->transaction_no }}
                        <x-slot:subtitle>{{ $soldAt?->format('M d, g:i A') }} · {{ $saleType }} · {{ $itemCount }} {{ Str::plural('item', $itemCount) }}</x-slot:subtitle>
                        <x-slot:aside>
                            <span class="text-sm font-extrabold tabular-nums text-slate-900">₱{{ number_format((float) $transaction->total_amount, 2) }}</span>
                            <span class="text-[11px] font-bold {{ $statusTone }}">{{ str_replace('_', ' ', ucfirst($transaction->displayStatus())) }}</span>
                        </x-slot:aside>
                        <x-slot:sheet_content>
                            <x-action-sheet :id="'sale-sheet-'.$transaction->id" :title="$transaction->transaction_no" :subtitle="$soldAt?->format('M d, Y g:i A')">
                                <x-slot:details>
                                    <div><dt class="text-xs font-semibold text-slate-500">Total</dt><dd class="font-bold text-slate-800">₱{{ number_format((float) $transaction->total_amount, 2) }}</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Status</dt><dd class="mt-0.5"><x-status-badge :status="$transaction->displayStatus()" /></dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Sale type</dt><dd class="font-bold text-slate-800">{{ $saleType }}@if ($transaction->online_platform)<span class="block text-xs font-medium text-slate-500">{{ $transaction->online_platform }}</span>@endif</dd></div>
                                    <div><dt class="text-xs font-semibold text-slate-500">Items</dt><dd class="font-bold text-slate-800">{{ $itemCount }}</dd></div>
                                    <div class="col-span-2"><dt class="text-xs font-semibold text-slate-500">Recorded by</dt><dd class="font-bold text-slate-800">{{ $transaction->user->name }}</dd></div>
                                </x-slot:details>
                                @if ($isOwner && $transaction->payment_status === 'paid')
                                    <x-button class="w-full" size="lg" variant="outline" icon="printer" :data-receipt-open="$transaction->id" :data-receipt-download="route('receipts.download', $transaction)">Receipt</x-button>
                                    <x-button class="w-full" size="lg" variant="outline" icon="download" :href="route('receipts.download', $transaction)">Download</x-button>
                                    <x-button class="w-full" size="lg" variant="outline" icon="restore" :data-refund-open="json_encode($transaction->refundDetails())">Refund</x-button>
                                @elseif ($isOwner && $transaction->payment_status === 'refunded')
                                    <x-button class="w-full" size="lg" variant="outline" icon="restore" :data-refund-open="json_encode($transaction->refundDetails())">Refund details</x-button>
                                @elseif ($isOwner)
                                    <p class="text-center text-xs font-semibold text-slate-500">The receipt is ready once this sale is paid.</p>
                                @endif
                            </x-action-sheet>
                        </x-slot:sheet_content>
                    </x-list-row>
                @endforeach
            </ul>

            <div class="relative mt-6 overflow-x-auto max-xl:hidden">
                <table class="stack-table w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
                        <tr>
                            <th class="px-3 py-3">Transaction no.</th>
                            <th class="px-3 py-3">Date and time</th>
                            <th class="px-3 py-3">Items</th>
                            <th class="px-3 py-3">Recorded by</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Sale type</th>
                            <th class="px-3 py-3">Status</th>
                            @if ($isOwner)
                                <th class="px-3 py-3">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($transactions as $transaction)
                            <tr class="transition hover:bg-rose-50/40" @if (\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)) data-just-saved @endif>
                                <td data-label="Transaction no." class="px-3 py-4 font-bold text-slate-900">{{ $transaction->transaction_no }}</td>
                                <td data-label="Date and time" class="whitespace-nowrap xl:max-2xl:whitespace-normal px-3 py-4 text-slate-600">{{ $transaction->transaction_date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') }}</td>
                                <td data-label="Items" class="px-3 py-4 font-bold text-slate-700">{{ $transaction->items->sum('quantity') }}</td>
                                <td data-label="Recorded by" class="px-3 py-4 text-slate-600">{{ $transaction->user->name }}</td>
                                <td data-label="Total" class="px-3 py-4 font-bold text-slate-700">₱{{ number_format((float) $transaction->total_amount, 2) }}</td>
                                <td data-label="Sale type" class="px-3 py-4 text-slate-600">
                                    {{ $transaction->sale_type === 'walk_in' ? 'Walk-in' : 'Online' }}
                                    @if ($transaction->online_platform)
                                        <span class="block text-xs font-medium text-slate-500">{{ $transaction->online_platform }}</span>
                                    @endif
                                </td>
                                <td data-label="Status" class="px-3 py-4">
                                    <x-status-badge :status="$transaction->displayStatus()" />
                                </td>
                                @if ($isOwner)
                                    <td data-label="Actions" class="px-3 py-4">
                                        @if ($transaction->payment_status === 'paid')
                                            <div class="flex items-center gap-1">
                                                <x-icon-button icon="printer" label="Print" :context="$transaction->transaction_no" :data-receipt-open="$transaction->id" :data-receipt-download="route('receipts.download', $transaction)" />
                                                <x-icon-button icon="download" label="Download" :context="$transaction->transaction_no" :href="route('receipts.download', $transaction)" />
                                                <x-icon-button icon="restore" label="Refund" :context="$transaction->transaction_no" :data-refund-open="json_encode($transaction->refundDetails())" />
                                            </div>
                                            <template id="receipt-template-{{ $transaction->id }}">
                                                @include('receipts.partials.document', ['transaction' => $transaction])
                                            </template>
                                        @elseif ($transaction->payment_status === 'refunded')
                                            <x-icon-button icon="restore" label="Refund details" :context="$transaction->transaction_no" :data-refund-open="json_encode($transaction->refundDetails())" />
                                        @else
                                            <span class="text-xs font-semibold text-slate-500">Receipt ready once paid</span>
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
        @include('sales.refund-dialog')

        <dialog class="sheet-dialog m-auto w-full max-w-xl overflow-visible border-0 bg-transparent p-0 backdrop:bg-slate-950/70" data-receipt-modal aria-labelledby="receipt-modal-title">
            <div class="sheet-dialog__panel max-h-[92dvh] w-full max-w-xl overflow-y-auto rounded-3xl border border-rose-100 bg-surface p-5 shadow-lift sm:p-6">
                <div class="flex items-start justify-between gap-4 border-b border-rose-100 pb-4">
                    <div>
                        <p class="text-sm font-bold text-rose-600">Receipt preview</p>
                        <h2 class="mt-1 text-xl font-bold" id="receipt-modal-title">Sales receipt</h2>
                    </div>
                    <x-button variant="outline" size="sm" data-receipt-close aria-label="Close receipt preview" autofocus>Close</x-button>
                </div>
                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-5" data-receipt-modal-content></div>
                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <x-button icon="printer" data-receipt-print aria-label="Print receipt">Print</x-button>
                    <x-button variant="outline" icon="download" href="#" data-receipt-download aria-label="Download receipt">Download</x-button>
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
                    receiptDownload.href = button.dataset.receiptDownload;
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
