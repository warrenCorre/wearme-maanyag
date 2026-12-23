@extends('layouts.app')

@section('title', 'Unpaid sales - Wear Me Maanyag')
@section('soft_nav', 'on')
@section('page_title', 'Unpaid sales')
@section('page_description', 'Track outstanding customer balances and settle them when payment is completed.')

@section('header_actions')
    <x-button icon="plus" :href="route('unpaid.create')" aria-label="New unpaid sale">New unpaid</x-button>
@endsection

@section('content')
    @php
        /** Cashiers record unpaid sales and payments; history, totals and customer contacts stay with the Owner. */
        $shortName = function (?string $name): string {
            $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];
            if ($parts === [] || $parts[0] === '') {
                return 'Unknown customer';
            }

            return count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $parts[0];
        };
        $activeType = $filters['type'] ?? 'all';
        $isCustomRange = ($filters['range'] ?? null) === 'custom' || ! empty($filters['from']) || ! empty($filters['to']);
        $baseQuery = ['tab' => $isCancelled ? 'cancelled' : ($isHistory ? 'history' : 'transactions')];
        $pillBase = 'shrink-0 whitespace-nowrap rounded-full border border-rose-200 px-4 py-1.5 text-sm font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 focus-visible:ring-offset-2';
        $pillOn = 'bg-rose-600 text-white';
        $pillOff = 'bg-surface text-slate-800 hover:bg-slate-100';
        $mainTabBase = 'inline-flex h-11 items-center rounded-full border px-3.5 text-sm sm:px-6 font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 focus-visible:ring-offset-2';
        $mainTabOn = 'border-rose-600 bg-rose-600 text-white';
        $longest = $followUps->first();
        $followUpClass = 'reveal group flex min-w-0 items-center gap-3 rounded-2xl border border-rose-100 bg-surface p-4 text-left shadow-card transition hover:border-rose-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-500';
        $mainTabOff = 'border-rose-200 bg-surface text-slate-800 hover:border-rose-300 hover:bg-rose-50';
    @endphp

    @if ($isOwner)
        {{-- Phones: the figures as small tiles instead of tall cards. --}}
        <section class="mb-4 grid grid-cols-2 gap-2 sm:hidden" aria-label="Unpaid summary">
            <div class="rounded-2xl border border-rose-100 bg-surface px-3 py-2.5 shadow-card">
                <span class="block font-display text-lg font-extrabold tabular-nums text-slate-900">{{ $pendingCount }}</span>
                <span class="block text-[11px] font-semibold text-slate-500">Unpaid sales</span>
            </div>
            <div class="rounded-2xl border border-rose-100 bg-surface px-3 py-2.5 shadow-card">
                <span class="block font-display text-lg font-extrabold tabular-nums text-rose-700">₱{{ number_format($pendingBalance, 2) }}</span>
                <span class="block text-[11px] font-semibold text-slate-500">Outstanding balance</span>
            </div>
            @if ($longest)
                <div class="col-span-2 flex items-center justify-between gap-3 rounded-2xl border border-amber-100 bg-surface px-3 py-2.5 shadow-card">
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-bold text-slate-900">{{ $longest['name'] }}</span>
                        <span class="block text-[11px] font-semibold text-slate-500">Waiting longest</span>
                    </span>
                    <span class="shrink-0 font-display text-lg font-extrabold tabular-nums text-amber-700">{{ $longest['wait'] }}</span>
                </div>
            @endif
        </section>

        <section class="mb-6 grid {{ $longest ? 'grid-cols-3' : 'grid-cols-2' }} gap-3 max-sm:hidden sm:gap-4">
            <x-stat-card label="Unpaid sales" compact :value="$pendingCount" hint="Not fully paid yet" icon="clock" :index="0" />
            <x-stat-card label="Outstanding balance" compact :value="'₱'.number_format($pendingBalance, 2)" hint="Still to collect" icon="unpaid" tone="alert" :index="1" />
            @if ($longest)
                <x-stat-card label="Waiting longest" compact :value="$longest['wait']" :hint="$longest['name']" icon="calendar" tone="warn" :index="2" />
            @endif
        </section>
    @endif

    <section class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
        <div class="border-b border-rose-100 pb-4">
            <h2 class="text-xl font-bold">
                {{ $isCancelled ? 'Cancelled sales' : ($isHistory ? 'Settled transactions' : 'Customer balances') }}
            </h2>
        </div>

        @if ($isOwner)
        <nav class="mt-5 flex flex-wrap items-center gap-2 sm:gap-3" aria-label="Unpaid transaction views">
            <a
                class="{{ $mainTabBase }} {{ ! $isHistory && ! $isCancelled ? $mainTabOn : $mainTabOff }}"
                href="{{ route('unpaid.index') }}"
                @if (! $isHistory && ! $isCancelled) aria-current="page" @endif
            >Unpaid</a>
            <a
                class="{{ $mainTabBase }} {{ $isHistory ? $mainTabOn : $mainTabOff }}"
                href="{{ route('unpaid.index', ['tab' => 'history']) }}"
                @if ($isHistory) aria-current="page" @endif
            >History</a>
            <a
                class="ml-auto inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 {{ $isCancelled ? 'bg-slate-200 text-slate-800' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800' }}"
                href="{{ route('unpaid.index', ['tab' => 'cancelled']) }}"
                @if ($isCancelled) aria-current="page" @endif
            ><x-icon name="archive" class="h-4 w-4" />Cancelled</a>
        </nav>
        @endif

        <form method="GET" action="{{ route('unpaid.index') }}" class="mt-3 space-y-3">
            <input type="hidden" name="tab" value="{{ $baseQuery['tab'] }}">

            <div class="flex flex-wrap items-center gap-2">
                <div class="max-sm:relative chip-row flex items-center gap-2 max-sm:-mx-5 max-sm:w-[calc(100%+2.5rem)] max-sm:overflow-x-auto max-sm:px-5 sm:contents">
                <a class="{{ $pillBase }} {{ $activeType === 'all' && ! $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('unpaid.index', $baseQuery) }}">All</a>
                <a class="{{ $pillBase }} {{ $activeType === 'online' ? $pillOn : $pillOff }}" href="{{ route('unpaid.index', $baseQuery + ['type' => 'online']) }}">Online orders</a>
                <a class="{{ $pillBase }} {{ $activeType === 'walk_in' ? $pillOn : $pillOff }}" href="{{ route('unpaid.index', $baseQuery + ['type' => 'walk_in']) }}">Walk-in</a>
                <a class="{{ $pillBase }} {{ $isCustomRange ? $pillOn : $pillOff }}" href="{{ route('unpaid.index', $baseQuery + ['type' => $activeType, 'range' => 'custom']) }}">Custom range</a>
                </div>

                <input type="hidden" name="type" value="{{ $activeType }}">
                @if ($isCustomRange)
                    <input type="hidden" name="range" value="custom">
                @endif

                <x-search-field :value="$filters['q'] ?? ''" placeholder="Search customers..." label="Search unpaid transactions" />
            </div>

            @if ($isCustomRange)
                <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-700">
                    <label for="filter_from">From</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_from" name="from" value="{{ $filters['from'] ?? '' }}">
                    <label for="filter_to">To</label>
                    <input class="rounded-lg border border-rose-200 px-3 py-1.5" type="date" id="filter_to" name="to" value="{{ $filters['to'] ?? '' }}">
                    <x-button type="submit" size="sm" variant="outline">Apply</x-button>
                </div>
            @endif

            @if ($filterErrors->any())
                <p class="rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-700" role="alert">
                    {{ $filterErrors->first() }} Showing unfiltered results.
                </p>
            @endif
        </form>

        @if ($transactions->isEmpty())
            @if ($isCancelled)
                <x-empty-state mood="happy" title="No cancelled sales">No unpaid sale has been cancelled.</x-empty-state>
            @elseif ($isHistory)
                <x-empty-state mood="thinking" title="Nothing found">No settled unpaid transactions match these filters.</x-empty-state>
            @elseif ($pendingCount === 0)
                <x-empty-state mood="happy" title="All settled">
                    No unpaid transactions have been recorded yet.
                    <x-slot:actions><a class="rounded-full border border-rose-600 bg-rose-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-rose-700 dark:hover:bg-rose-500" href="{{ route('unpaid.create') }}">New unpaid</a></x-slot:actions>
                </x-empty-state>
            @else
                <x-empty-state mood="thinking" title="Nothing found">
                    No unpaid transactions match these filters.
                    <x-slot:actions><a class="rounded-full border border-rose-200 bg-surface px-4 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50" href="{{ route('unpaid.index') }}">Clear filters</a></x-slot:actions>
                </x-empty-state>
            @endif
        @else
            {{-- Phones, tablets and small laptops: compact rows. A row opens the same Update or receipt window as the table's button. --}}
            <ul class="mt-4 divide-y divide-rose-100 xl:hidden" aria-label="{{ $isCancelled ? 'Cancelled sales' : ($isHistory ? 'Settled transactions' : 'Customer balances') }}">
                @foreach ($transactions as $transaction)
                    @php
                        $payment = $transaction->unpaidPayment;
                        $rowName = $isOwner ? ($transaction->customer_name ?? 'Unknown Customer') : $shortName($transaction->customer_name);
                        $rowBalance = (float) ($payment?->balance ?? 0);
                        $rowType = $transaction->sale_type === 'online' ? 'Online' : 'Walk-in';
                        $recordedAt = $transaction->transaction_date?->copy()?->setTimezone('Asia/Manila');
                        $cancelledAt = $payment?->cancelled_at?->copy()?->setTimezone('Asia/Manila');
                        $settledAt = ($payment?->payment_date ?? $transaction->transaction_date)?->copy()?->setTimezone('Asia/Manila');
                        $cancelReason = \App\Models\SalesTransaction::CANCEL_REASONS[$payment?->cancel_reason] ?? 'No reason';
                    @endphp
                    @if ($isCancelled)
                        <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)" :sheet="'unpaid-sheet-'.$transaction->id">
                            {{ $rowName }}
                            <x-slot:subtitle>Cancelled {{ $cancelledAt?->format('M d') ?? '—' }} · {{ $cancelReason }}</x-slot:subtitle>
                            <x-slot:aside><span class="text-sm font-extrabold tabular-nums text-slate-500 line-through">₱{{ number_format((float) $transaction->total_amount, 2) }}</span></x-slot:aside>
                            <x-slot:sheet_content>
                                <x-action-sheet :id="'unpaid-sheet-'.$transaction->id" :title="$rowName" :subtitle="$transaction->transaction_no">
                                    <x-slot:details>
                                        <div><dt class="text-xs font-semibold text-slate-500">Amount</dt><dd class="font-bold text-slate-800">₱{{ number_format((float) $transaction->total_amount, 2) }}</dd></div>
                                        <div><dt class="text-xs font-semibold text-slate-500">Sale type</dt><dd class="font-bold text-slate-800">{{ $rowType }}</dd></div>
                                        <div><dt class="text-xs font-semibold text-slate-500">Cancelled</dt><dd class="font-bold text-slate-800">{{ $cancelledAt?->format('M d, Y g:i A') ?? '—' }}<span class="block text-xs font-medium text-slate-500">{{ $cancelReason }} · {{ $payment?->cancelledBy?->name ?? 'Unknown' }}</span></dd></div>
                                        <div><dt class="text-xs font-semibold text-slate-500">Recorded</dt><dd class="font-bold text-slate-800">{{ $recordedAt?->format('M d, Y g:i A') ?? '—' }}</dd></div>
                                    </x-slot:details>
                                    <p class="text-center text-xs font-semibold text-slate-500">Its items went back into stock.</p>
                                </x-action-sheet>
                            </x-slot:sheet_content>
                        </x-list-row>
                    @elseif ($isHistory)
                        <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)" :press="'unpaid-receipt-'.$transaction->id">
                            {{ $rowName }}
                            <x-slot:subtitle>Settled {{ $settledAt?->format('M d, Y') ?? '—' }} · {{ $rowType }}</x-slot:subtitle>
                            <x-slot:aside>
                                <span class="text-sm font-extrabold tabular-nums text-slate-900">₱{{ number_format((float) $transaction->total_amount, 2) }}</span>
                                <span class="text-[11px] font-bold text-emerald-700">Paid</span>
                            </x-slot:aside>
                        </x-list-row>
                    @else
                        <x-list-row :saved="\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)" :press="'unpaid-update-'.$transaction->id">
                            {{ $rowName }}
                            <x-slot:subtitle>{{ $rowType }}@if ($transaction->online_platform) ({{ $transaction->online_platform }})@endif · {{ $recordedAt?->format('M d') ?? '—' }}</x-slot:subtitle>
                            <x-slot:aside>
                                <span class="text-sm font-extrabold tabular-nums text-rose-700">₱{{ number_format($rowBalance, 2) }}</span>
                                <span class="text-[11px] font-semibold text-slate-500">of ₱{{ number_format((float) $transaction->total_amount, 2) }}</span>
                            </x-slot:aside>
                        </x-list-row>
                    @endif
                @endforeach
            </ul>

            <div class="relative mt-6 overflow-x-auto max-xl:hidden">
                <table class="stack-table w-full min-w-[940px] text-left text-sm">
                    <thead class="border-b border-rose-200 bg-rose-50/60 text-xs font-semibold text-rose-800/80">
                        <tr>
                            <th class="px-3 py-3">Customer</th>
                            <th class="px-3 py-3">Items</th>
                            <th class="px-3 py-3">Sale type</th>
                            <th class="px-3 py-3">{{ $isHistory || $isCancelled ? 'Amount' : 'Total and balance' }}</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">{{ $isCancelled ? 'Cancelled and recorded' : ($isHistory ? 'Settled and recorded' : 'Date and time') }}</th>
                            <th class="px-3 py-3">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-rose-200/80">
                        @foreach ($transactions as $transaction)
                            @php
                                $payment = $transaction->unpaidPayment;
                                $customerName = $isOwner ? ($transaction->customer_name ?? 'Unknown Customer') : $shortName($transaction->customer_name);
                                $customerContact = $isOwner ? ($transaction->customer_contact ?? 'No contact') : null;
                                $totalBalance = (float) ($payment?->balance ?? 0);
                                $paidPercent = (float) $transaction->total_amount > 0 ? (int) round(max(0, min(100, (1 - $totalBalance / (float) $transaction->total_amount) * 100))) : null;

                                $date = $transaction->transaction_date;

                                $itemRows = $transaction->items->map(fn ($item) => [
                                    'name' => $item->product?->product_name ?? 'Product unavailable',
                                    'code' => $item->product?->product_code,
                                    'image' => $item->product?->imageUrl(),
                                    'quantity' => (int) $item->quantity,
                                    'unit_price' => number_format((float) $item->unit_price, 2),
                                    'subtotal' => number_format((float) $item->subtotal, 2),
                                ])->values();
                                $historyRows = ($payment?->entries ?? collect())->map(fn ($entry) => [
                                    'at' => $entry->created_at?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A'),
                                    'type' => match ($entry->entry_type) {
                                        'initial' => 'Paid at recording',
                                        'legacy' => 'Earlier payments (before history tracking)',
                                        default => 'Payment',
                                    },
                                    'amount' => number_format((float) $entry->amount, 2),
                                    'balance_after' => number_format((float) $entry->balance_after, 2),
                                    'by' => $entry->recordedBy?->name,
                                ])->values();

                                $canCancel = $isOwner && ! $isHistory && ! $isCancelled
                                    && $transaction->payment_status === 'unpaid' && (float) ($payment?->amount_paid ?? 0) === 0.0;
                            @endphp

                            <tr class="transition hover:bg-rose-50/40" @if (\App\Services\StoreActivityRecorder::wasJustSaved('sale', $transaction->id)) data-just-saved @endif>
                                <td data-label="Customer" class="px-3 py-4"><div>
                                    <p class="font-bold text-slate-900" data-customer-label>
                                        {{ $customerName }}
                                    </p>

                                    @if ($customerContact !== null)
                                        <p class="mt-1 text-xs font-medium text-slate-500">
                                            {{ $customerContact }}
                                        </p>
                                    @endif</div></td>

                                <td data-label="Items" class="px-3 py-4">
                                    @if ($transaction->items->isNotEmpty())
                                        <div class="space-y-1">
                                            @foreach ($transaction->items as $item)
                                                <p class="font-bold text-slate-700">
                                                    {{ $item->product?->product_name ?? 'Product unavailable' }}
                                                    <span class="whitespace-nowrap text-xs font-medium text-slate-500">× {{ $item->quantity }}</span>
                                                </p>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="font-bold text-slate-700">
                                            Product unavailable
                                        </p>
                                    @endif

                                </td>

                                <td data-label="Sale type" class="px-3 py-4 text-slate-600"><div>
                                    {{ $transaction->sale_type === 'online' ? 'Online' : 'Walk-in' }}

                                    @if ($transaction->online_platform)
                                        <span class="block text-xs font-medium text-slate-500">
                                            {{ $transaction->online_platform }}
                                        </span>
                                    @endif</div></td>

                                <td data-label="{{ $isHistory || $isCancelled ? 'Amount' : 'Total and balance' }}" class="px-3 py-4"><div>
                                    <p class="font-bold text-slate-700">
                                        ₱{{ number_format((float) $transaction->total_amount, 2) }}
                                    </p>

                                    @unless ($isHistory || $isCancelled)
                                        <p class="mt-1 text-xs font-bold text-rose-600">
                                            Balance: ₱{{ number_format($totalBalance, 2) }}
                                        </p>
                                        @if ($paidPercent !== null)
                                            <div class="mt-2 h-1.5 w-28 overflow-hidden rounded-full bg-rose-100" role="img" aria-label="{{ $paidPercent }}% paid" title="{{ $paidPercent }}% paid">
                                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ $paidPercent }}%"></div>
                                            </div>
                                        @endif
                                    @endunless</div></td>

                                <td data-label="Status" class="px-3 py-4">
                                    <x-status-badge :status="$transaction->payment_status" />
                                </td>

                                <td data-label="{{ $isCancelled ? 'Cancelled and recorded' : ($isHistory ? 'Settled and recorded' : 'Date and time') }}" class="px-3 py-4 text-slate-600 xl:whitespace-nowrap"><div class="min-w-0">
                                    @if ($isCancelled)
                                        <p class="font-bold text-slate-700">
                                            Cancelled {{ $payment?->cancelled_at?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—' }}
                                        </p>
                                        <p class="mt-1 text-xs font-medium text-slate-500">
                                            {{ \App\Models\SalesTransaction::CANCEL_REASONS[$payment?->cancel_reason] ?? 'No reason' }} · {{ $payment?->cancelledBy?->name ?? 'Unknown' }}
                                        </p>
                                        <p class="mt-1 text-xs font-medium text-slate-500">
                                            Recorded {{ $date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—' }}
                                        </p>
                                    @elseif ($isHistory)
                                        @php($settledAt = $payment?->payment_date ?? $date)
                                        <p class="font-bold text-slate-700">
                                            {{ $settledAt?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—' }}
                                        </p>
                                        <p class="mt-1 text-xs font-medium text-slate-500">
                                            Recorded {{ $date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—' }}
                                        </p>
                                    @else
                                        {{ $date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—' }}
                                    @endif
                                </div></td>

                                <td data-label="Actions" class="px-3 py-4">
                                    @if ($isCancelled)
                                        <span class="text-xs font-medium text-slate-500">Stock returned</span>
                                    @elseif ($isHistory)
                                        <x-icon-button
                                            icon="eye"
                                            label="View receipt"
                                            :context="$transaction->transaction_no"
                                            :id="'unpaid-receipt-'.$transaction->id"
                                            data-receipt-open
                                            :data-receipt-url="route('unpaid.receipt', $transaction)"
                                            :data-receipt-pdf-url="route('unpaid.receipt.pdf', $transaction)"
                                            :data-receipt-title="$transaction->transaction_no"
                                        />
                                    @else
                                    <x-button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        icon="pencil"
                                        :id="'unpaid-update-'.$transaction->id"
                                        data-transaction-open
                                        :data-transaction-url="route('unpaid.transaction.update', $transaction)"
                                        :data-customer-name="$isOwner ? $customerName : ''"
                                        :data-customer-contact="$isOwner ? $customerContact : ''"
                                        :data-delivery-address="$isOwner ? $transaction->delivery_address : ''"
                                        :data-amount-paid="number_format((float) ($payment?->amount_paid ?? 0), 2, '.', '')"
                                        :data-total-amount="number_format((float) $transaction->total_amount, 2, '.', '')"
                                        :data-balance="number_format($totalBalance, 2, '.', '')"
                                        :data-items="$itemRows->toJson()"
                                        :data-history="$isOwner ? $historyRows->toJson() : '[]'"
                                        :data-cancel-url="$canCancel ? route('unpaid.cancel', $transaction) : ''"
                                        :data-cancel-label="$transaction->transaction_no.' · ₱'.number_format((float) $transaction->total_amount, 2)"
                                    >Update</x-button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $transactions->links() }}
            </div>
        @endif
    </section>

    {{-- With only a few unpaid sales the list above already shows them all, and the card names the first. --}}
    @if ($followUps->isNotEmpty() && ! $isHistory && ! $isCancelled && $pendingCount > $followUps->count())
        <section class="mt-6" aria-labelledby="follow-up-first">
            <h2 id="follow-up-first" class="text-lg font-bold">Follow up first</h2>
            <div class="mt-3 grid gap-3 sm:gap-4 md:grid-cols-3">
                @foreach ($followUps as $followUp)
                    @if ($transactions->contains('id', $followUp['id']))
                        <button class="{{ $followUpClass }}" style="--i: {{ $loop->index }}" type="button" data-press-for="unpaid-update-{{ $followUp['id'] }}" aria-haspopup="dialog">
                    @else
                        <a class="{{ $followUpClass }}" style="--i: {{ $loop->index }}" href="{{ route('unpaid.index', ['page' => $followUp['page']]) }}">
                    @endif
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700"><x-icon name="clock" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-slate-900">{{ $followUp['name'] }}</span>
                            <span class="block text-xs font-medium text-slate-500">{{ $followUp['wait'] === 'Today' ? 'Recorded today' : 'Waiting '.$followUp['wait'] }}</span>
                        </span>
                        <span class="shrink-0 text-sm font-extrabold tabular-nums text-rose-700">₱{{ number_format($followUp['balance'], 2) }}</span>
                        <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-hover:translate-x-0.5" />
                    @if ($transactions->contains('id', $followUp['id']))
                        </button>
                    @else
                        </a>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    @if ($isOwner && ! $isHistory && ! $isCancelled && $transactions->isNotEmpty())
        <dialog
            class="sheet-dialog m-auto w-full max-w-md rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/70"
            data-cancel-modal
            aria-labelledby="cancel-modal-title"
        >
            <form class="p-5 sm:p-6" method="POST" data-cancel-form>
                @csrf
                @method('PATCH')
                <h2 class="text-xl font-bold" id="cancel-modal-title">Cancel this unpaid sale?</h2>
                <p class="mt-1 text-sm font-bold text-rose-700" data-cancel-label></p>
                <p class="mt-2 text-sm text-slate-600">Its items go back into stock and it stops counting in sales and unpaid totals. The record is kept under Cancelled.</p>
                <fieldset class="mt-4 space-y-2">
                    <legend class="text-sm font-bold text-slate-700">Reason</legend>
                    @foreach (\App\Models\SalesTransaction::CANCEL_REASONS as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-rose-200 px-4 py-2.5 text-sm font-bold text-slate-700 has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50">
                            <input class="accent-rose-600" type="radio" name="reason" value="{{ $value }}" required>
                            {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
                <div class="mt-5 flex justify-end gap-3">
                    <x-button variant="outline" data-cancel-close>Keep sale</x-button>
                    <x-button type="submit" icon="trash">Cancel sale</x-button>
                </div>
            </form>
        </dialog>
        <script>
            (() => {
                const cancelModal = document.querySelector('[data-cancel-modal]');
                const cancelForm = cancelModal?.querySelector('[data-cancel-form]');
                // Delegated, because the opener lives in the update window further down the page.
                document.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-cancel-open]');
                    if (!button || !button.dataset.cancelUrl) {
                        return;
                    }
                    cancelForm.action = button.dataset.cancelUrl;
                    cancelForm.reset();
                    cancelModal.querySelector('[data-cancel-label]').textContent = button.dataset.cancelLabel ?? '';
                    cancelModal.showModal();
                });
                cancelModal?.querySelector('[data-cancel-close]')?.addEventListener('click', () => cancelModal.close());
            })();
        </script>
    @endif

    @if (! $isHistory && ! $isCancelled && $transactions->isNotEmpty())
        <dialog
            class="sheet-dialog m-auto max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/70"
            data-transaction-modal
            aria-labelledby="transaction-modal-title"
        >
            <div class="p-5 sm:p-6">
                <div class="sticky top-0 z-10 -mx-5 -mt-5 flex items-center justify-between gap-4 border-b border-rose-100 bg-surface px-5 py-4 sm:-mx-6 sm:-mt-6 sm:px-6">
                    <div>
                        <p class="text-sm font-bold text-rose-600" data-transaction-customer></p>

                        <h2
                            class="mt-1 text-xl font-bold"
                            id="transaction-modal-title"
                        >
                            Update unpaid sale
                        </h2>
                    </div>

                    <x-button variant="outline" size="sm" data-transaction-close>Close</x-button>
                </div>

                <div class="mt-5 rounded-xl bg-slate-50 p-4">
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <p class="text-xs font-bold text-slate-500">
                                Total
                            </p>

                            <p class="mt-1 text-lg font-bold text-slate-900">
                                ₱<span data-transaction-total>0.00</span>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-bold text-slate-500">
                                Paid
                            </p>

                            <p class="mt-1 text-lg font-bold text-emerald-600">
                                ₱<span data-transaction-paid>0.00</span>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs font-bold text-slate-500">
                                Balance
                            </p>

                            <p class="mt-1 text-lg font-bold text-rose-600">
                                ₱<span data-transaction-balance>0.00</span>
                            </p>
                        </div>
                    </div>
                </div>

                <form
                    class="mt-5 space-y-5"
                    method="POST"
                    data-transaction-form
                >
                    @csrf
                    @method('PATCH')

                    <div>
                        <input type="hidden" name="expected_amount_paid" data-expected-paid>

                        <label
                            class="text-sm font-bold text-slate-700"
                            for="transaction_payment_amount"
                        >
                            Record new payment
                        </label>

                        <div class="mt-2 flex gap-2">
                            <div class="relative flex-1">
                                <span class="absolute left-3 top-2.5 text-sm font-bold text-slate-500">
                                    ₱
                                </span>

                                <input
                                    class="w-full rounded-xl border border-rose-200 bg-surface py-3 pl-9 pr-4 text-sm text-slate-900 shadow-sm outline-none transition hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                    id="transaction_payment_amount"
                                    name="payment_amount"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    inputmode="decimal"
                                    data-payment-amount
                                >
                            </div>

                            <x-button class="h-auto" variant="outline" size="sm" data-pay-full>Pay all</x-button>
                        </div>

                        <p class="mt-2 text-sm font-bold text-slate-700">
                            Remaining balance after this payment:
                            <span class="text-rose-600">₱<span data-remaining-balance>0.00</span></span>
                        </p>

                        <p class="mt-1 text-xs font-bold text-rose-700" data-payment-error role="alert" hidden></p>

                        <p class="mt-1 text-xs font-medium text-slate-500">
                            {{ $isOwner ? 'Enter only the new payment. Leave blank to save customer details without a payment.' : 'Enter only the new payment the customer just made.' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-bold text-slate-500">
                            Items in this sale
                        </p>

                        <ul class="mt-2 space-y-2" data-transaction-items></ul>
                    </div>

                    @if ($isOwner)
                    <div>
                        <p class="text-xs font-bold text-slate-500">
                            Payment history
                        </p>

                        <ul class="mt-2 divide-y divide-rose-200/80 rounded-xl border border-rose-200 text-sm" data-payment-history></ul>
                    </div>
                    @endif

                    @if ($isOwner)
                        <fieldset class="border-t border-rose-100 pt-4">
                            <legend class="float-left w-full text-xs font-bold text-slate-500">Customer details</legend>
                            <div class="clear-both grid gap-4 pt-3 sm:grid-cols-2">
                            <div>
                                <label
                                    class="text-sm font-bold text-slate-700"
                                    for="transaction_customer_name"
                                >
                                    Customer Name
                                </label>

                                <input
                                    class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                    id="transaction_customer_name"
                                    name="customer_name"
                                    type="text"
                                    maxlength="150"
                                    required
                                >
                            </div>

                            <div>
                                <label
                                    class="text-sm font-bold text-slate-700"
                                    for="transaction_customer_contact"
                                >
                                    Customer Contact
                                </label>

                                <input
                                    class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                    id="transaction_customer_contact"
                                    name="customer_contact"
                                    type="text"
                                    maxlength="20"
                                    required
                                >
                            </div>

                            <div class="sm:col-span-2">
                                <label
                                    class="text-sm font-bold text-slate-700"
                                    for="transaction_delivery_address"
                                >
                                    Delivery Address (optional)
                                </label>

                                <textarea
                                    rows="2"
                                    class="mt-2 w-full rounded-xl border border-rose-200 bg-surface px-4 py-3 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 hover:border-rose-300 focus:border-rose-500 focus:ring-4 focus:ring-rose-100"
                                    id="transaction_delivery_address"
                                    name="delivery_address"
                                    maxlength="255"
                                ></textarea>
                            </div>
                            </div>
                        </fieldset>
                    @endif

                    <div class="sticky bottom-0 z-10 -mx-5 -mb-5 flex flex-wrap items-center justify-end gap-3 border-t border-rose-100 bg-surface px-5 py-4 sm:-mx-6 sm:-mb-6 sm:px-6">
                        @if ($isOwner)
                            <button
                                type="button"
                                class="mr-auto inline-flex items-center gap-1.5 rounded-full px-3 py-2 text-xs font-bold text-rose-700 transition hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
                                data-cancel-open
                                data-cancel-from-update
                                hidden
                            >
                                <x-icon name="trash" class="h-4 w-4" />
                                Cancel sale
                            </button>
                        @endif

                        <x-button variant="outline" data-transaction-cancel>Close</x-button>

                        <x-button type="submit" icon="check">Save</x-button>
                    </div>
                </form>
            </div>
        </dialog>

        <script>
            const transactionModal = document.querySelector('[data-transaction-modal]');
            const transactionForm = transactionModal?.querySelector('[data-transaction-form]');

            const customerNameInput = transactionModal?.querySelector('#transaction_customer_name');
            const customerContactInput = transactionModal?.querySelector('#transaction_customer_contact');
            const deliveryAddressInput = transactionModal?.querySelector('#transaction_delivery_address');
            const paymentInput = transactionModal?.querySelector('[data-payment-amount]');
            const expectedPaidInput = transactionModal?.querySelector('[data-expected-paid]');
            const remainingBalance = transactionModal?.querySelector('[data-remaining-balance]');
            const paymentError = transactionModal?.querySelector('[data-payment-error]');
            const itemsList = transactionModal?.querySelector('[data-transaction-items]');
            const historyList = transactionModal?.querySelector('[data-payment-history]');
            let currentBalanceCents = 0;

            function textElement(tag, className, text) {
                const element = document.createElement(tag);
                element.className = className;
                element.textContent = text;

                return element;
            }

            function renderItems(items) {
                itemsList.replaceChildren(...items.map((item) => {
                    const row = document.createElement('li');
                    row.className = 'flex items-center gap-3 rounded-xl border border-slate-100 p-2';

                    if (item.image) {
                        const image = document.createElement('img');
                        image.className = 'h-12 w-12 rounded-lg border border-slate-200 object-cover';
                        image.src = item.image;
                        image.alt = item.name;
                        row.append(image);
                    } else {
                        row.append(textElement('div', 'flex h-12 w-12 items-center justify-center rounded-lg bg-slate-100 text-[10px] font-bold text-slate-500', 'No image'));
                    }

                    const details = document.createElement('div');
                    details.className = 'min-w-0 flex-1';
                    details.append(
                        textElement('p', 'truncate text-sm font-bold text-slate-900', item.name),
                        textElement('p', 'text-xs font-medium text-slate-500', (item.code ? item.code + ' · ' : '') + 'Qty ' + item.quantity + ' × ₱' + item.unit_price)
                    );

                    row.append(details, textElement('p', 'text-sm font-bold text-slate-900', '₱' + item.subtotal));

                    return row;
                }));
            }

            function renderHistory(entries) {
                if (!historyList) {
                    return;
                }

                if (entries.length === 0) {
                    historyList.replaceChildren(textElement('li', 'p-3 text-slate-500', 'No payments recorded yet.'));

                    return;
                }

                historyList.replaceChildren(...entries.map((entry) => {
                    const row = document.createElement('li');
                    row.className = 'flex items-start justify-between gap-3 p-3';

                    const left = document.createElement('div');
                    left.append(
                        textElement('p', 'font-bold text-slate-800', entry.type),
                        textElement('p', 'text-xs font-medium text-slate-500', [entry.at, entry.by].filter(Boolean).join(' · '))
                    );

                    const right = document.createElement('div');
                    right.className = 'text-right';
                    right.append(
                        textElement('p', 'font-bold text-emerald-600', '₱' + entry.amount),
                        textElement('p', 'text-xs font-medium text-slate-500', 'Balance ₱' + entry.balance_after)
                    );

                    row.append(left, right);

                    return row;
                }));
            }

            function updateRemaining() {
                const entered = Math.round((parseFloat(paymentInput.value) || 0) * 100);
                const tooMuch = entered > currentBalanceCents;

                remainingBalance.textContent = (Math.max(currentBalanceCents - entered, 0) / 100).toFixed(2);
                paymentError.hidden = !tooMuch;
                paymentError.textContent = tooMuch ? 'The payment cannot exceed the remaining balance.' : '';
                transactionForm.querySelector('[type="submit"]').disabled = tooMuch;
            }

            paymentInput?.addEventListener('input', updateRemaining);
            transactionModal?.querySelector('[data-pay-full]')?.addEventListener('click', () => {
                paymentInput.value = (currentBalanceCents / 100).toFixed(2);
                updateRemaining();
            });
            transactionForm?.addEventListener('submit', () => {
                transactionForm.querySelector('[type="submit"]').disabled = true;
            });

            const transactionTotal = transactionModal?.querySelector('[data-transaction-total]');
            const transactionPaid = transactionModal?.querySelector('[data-transaction-paid]');
            const transactionBalance = transactionModal?.querySelector('[data-transaction-balance]');

            function closeTransactionModal() {
                if (!transactionModal) {
                    return;
                }

                transactionModal.close();
                document.body.classList.remove('overflow-hidden');
            }

            document.querySelectorAll('[data-transaction-open]').forEach((button) => {
                button.addEventListener('click', () => {
                    if (!transactionModal || !transactionForm) {
                        return;
                    }

                    transactionForm.action = button.dataset.transactionUrl;

                    if (customerNameInput) {
                        customerNameInput.value = button.dataset.customerName ?? '';
                        customerContactInput.value = button.dataset.customerContact ?? '';
                        deliveryAddressInput.value = button.dataset.deliveryAddress ?? '';
                    }
                    expectedPaidInput.value = button.dataset.amountPaid ?? '0';
                    paymentInput.value = '';
                    currentBalanceCents = Math.round(parseFloat(button.dataset.balance ?? '0') * 100);
                    renderItems(JSON.parse(button.dataset.items ?? '[]'));
                    renderHistory(JSON.parse(button.dataset.history ?? '[]'));
                    updateRemaining();

                    transactionModal.querySelector('[data-transaction-customer]').textContent = button.closest('tr')?.querySelector('[data-customer-label]')?.textContent.trim() ?? '';
                    transactionTotal.textContent = button.dataset.totalAmount ?? '0.00';
                    transactionPaid.textContent = button.dataset.amountPaid ?? '0.00';
                    transactionBalance.textContent = button.dataset.balance ?? '0.00';

                    const cancelFromUpdate = transactionModal.querySelector('[data-cancel-from-update]');
                    if (cancelFromUpdate) {
                        cancelFromUpdate.dataset.cancelUrl = button.dataset.cancelUrl ?? '';
                        cancelFromUpdate.dataset.cancelLabel = button.dataset.cancelLabel ?? '';
                        cancelFromUpdate.hidden = !button.dataset.cancelUrl;
                    }

                    transactionModal.showModal();
                    document.body.classList.add('overflow-hidden');

                    paymentInput.focus();
                });
            });

            transactionModal?.querySelector('[data-transaction-close]')?.addEventListener(
                'click',
                closeTransactionModal
            );

            transactionModal?.querySelector('[data-transaction-cancel]')?.addEventListener(
                'click',
                closeTransactionModal
            );

            // The cancel link hands over to the confirmation window, so close the update window first.
            transactionModal?.querySelector('[data-cancel-from-update]')?.addEventListener(
                'click',
                closeTransactionModal
            );

            transactionModal?.addEventListener('click', (event) => {
                const rect = transactionModal.getBoundingClientRect();

                const clickedInside =
                    event.clientX >= rect.left &&
                    event.clientX <= rect.right &&
                    event.clientY >= rect.top &&
                    event.clientY <= rect.bottom;

                // A click just outside must not throw away a payment that was typed; Close and Cancel still do.
                if (!clickedInside && paymentInput.value.trim() === '') {
                    closeTransactionModal();
                }
            });

            transactionModal?.addEventListener('close', () => {
                document.body.classList.remove('overflow-hidden');
            });
        </script>
    @endif

    @if ($isHistory)
        <style id="receipt-screen-style">
            #receipt-print-root { display: none; }
            @media print {
                body > *:not(#receipt-print-root) { display: none !important; }
                #receipt-print-root { display: block !important; }
                #receipt-print-root .receipt-print-area { max-width: none !important; width: 100% !important; margin: 0 !important; padding: 3mm !important; box-shadow: none !important; }
                html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
            }
        </style>

        <dialog
            class="sheet-dialog m-auto w-full max-w-md rounded-3xl border border-rose-100 bg-surface p-0 shadow-lift backdrop:bg-slate-950/70"
            data-receipt-modal
            aria-labelledby="receipt-modal-title"
        >
            <div class="p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4 border-b border-rose-100 pb-4">
                    <div>
                        <p class="text-sm font-bold text-rose-600">Receipt</p>
                        <h2 class="mt-1 text-xl font-bold" id="receipt-modal-title" data-receipt-title>Receipt</h2>
                    </div>
                    <x-button variant="outline" size="sm" data-receipt-close>Close</x-button>
                </div>

                <fieldset class="mt-4 flex items-center gap-4 text-sm font-bold text-slate-700">
                    <legend class="sr-only">Receipt paper width</legend>
                    <span>Paper width</span>
                    <label class="flex items-center gap-1.5"><input type="radio" name="receipt_width" value="80" checked> 80 mm</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="receipt_width" value="58"> 58 mm</label>
                </fieldset>

                <div class="relative mt-4 max-h-[55vh] overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 p-2" data-receipt-body>
                    <p class="p-4 text-sm font-medium text-slate-500">Loading receipt...</p>
                </div>

                <div class="mt-5 flex flex-wrap gap-3">
                    <x-button icon="printer" data-receipt-print aria-label="Print receipt">Print</x-button>
                    <x-button variant="outline" icon="download" href="#" data-receipt-pdf aria-label="Download PDF">Download</x-button>
                </div>
            </div>
        </dialog>

        <div id="receipt-print-root" aria-hidden="true"></div>

        <script>
            (() => {
                const modal = document.querySelector('[data-receipt-modal]');
                const body = modal.querySelector('[data-receipt-body]');
                const title = modal.querySelector('[data-receipt-title]');
                const pdfLink = modal.querySelector('[data-receipt-pdf]');
                const printRoot = document.getElementById('receipt-print-root');
                let pdfBase = '';

                const width = () => modal.querySelector('input[name="receipt_width"]:checked').value;

                const syncPdfLink = () => {
                    pdfLink.href = pdfBase + '?width=' + width();
                    body.style.maxWidth = width() === '58' ? '260px' : '340px';
                    body.style.marginInline = 'auto';
                };

                const closeModal = () => {
                    modal.close();
                    document.body.classList.remove('overflow-hidden');
                };

                document.querySelectorAll('[data-receipt-open]').forEach((button) => {
                    button.addEventListener('click', async () => {
                        pdfBase = button.dataset.receiptPdfUrl;
                        title.textContent = button.dataset.receiptTitle;
                        body.innerHTML = '<p class="p-4 text-sm font-medium text-slate-500">Loading receipt...</p>';
                        syncPdfLink();
                        modal.showModal();
                        document.body.classList.add('overflow-hidden');

                        try {
                            const response = await fetch(button.dataset.receiptUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });

                            if (!response.ok) {
                                throw new Error('Receipt unavailable');
                            }

                            body.innerHTML = await response.text();
                        } catch (error) {
                            body.innerHTML = '<p class="p-4 text-sm font-bold text-rose-700">This receipt could not be loaded.</p>';
                        }
                    });
                });

                modal.querySelectorAll('input[name="receipt_width"]').forEach((input) => input.addEventListener('change', syncPdfLink));
                modal.querySelector('[data-receipt-close]').addEventListener('click', closeModal);
                modal.addEventListener('close', () => document.body.classList.remove('overflow-hidden'));

                modal.addEventListener('click', (event) => {
                    const rect = modal.getBoundingClientRect();
                    const inside = event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom;

                    if (!inside) {
                        closeModal();
                    }
                });

                modal.querySelector('[data-receipt-print]').addEventListener('click', () => {
                    const pageStyle = document.createElement('style');
                    pageStyle.id = 'receipt-page-style';
                    pageStyle.textContent = '@page { size: ' + width() + 'mm auto; margin: 0; }';
                    document.head.appendChild(pageStyle);
                    printRoot.innerHTML = body.innerHTML;

                    window.addEventListener('afterprint', () => {
                        pageStyle.remove();
                        printRoot.innerHTML = '';
                    }, { once: true });

                    window.print();
                });
            })();
        </script>
    @endif
@endsection
