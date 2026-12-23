@extends('layouts.app')

@section('title', 'Receipt Generation - Wear Me Maanyag')
@section('soft_nav', route('receipts.index', absolute: false))
@section('page_title', 'Receipt Generation')
@section('page_description', 'Select a completed transaction, preview its receipt, then print or download it.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="$back['url']" :aria-label="$back['label']">Back</x-button>
@endsection

@section('content')
    {{-- Wide screens: both cards fill the screen and scroll inside, so Print and Download stay in view. --}}
    <section class="grid gap-6 short:gap-4 xl:h-(--page-room) xl:min-h-96 xl:grid-cols-[minmax(0,1fr)_minmax(360px,0.9fr)]">
        <div class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:min-h-0 xl:flex-col">
            <div class="border-b border-rose-100 pb-4 short:pb-3">
                <p class="text-sm font-bold text-rose-600">Receipt history</p>
                <h2 class="mt-1 text-xl font-bold">Recent transactions</h2>
            </div>

            @if ($transactions->isEmpty())
                <x-empty-state>No paid transactions are available for receipt generation yet.</x-empty-state>
            @else
                <div class="relative mt-5 space-y-3 short:mt-3 short:space-y-2 xl:-mr-2 xl:min-h-0 xl:overflow-y-auto xl:pr-2" data-receipt-list>
                    @foreach ($transactions as $transactionItem)
                        <a class="block rounded-xl border-2 px-4 py-3 transition short:py-2 {{ $selectedTransaction?->id === $transactionItem->id ? 'border-rose-500 bg-rose-50' : 'border-slate-200 hover:border-rose-300 hover:bg-rose-50/40' }}" href="{{ route('receipts.index', ['transaction' => $transactionItem]) }}" @if ($selectedTransaction?->id === $transactionItem->id) aria-current="true" @endif>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="text-sm font-bold">{{ $transactionItem->transaction_no }}</p>
                                    <p class="mt-1 text-xs font-medium text-slate-500">{{ $transactionItem->transaction_date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') }} · {{ $transactionItem->items->sum('quantity') }} {{ Str::plural('item', (int) $transactionItem->items->sum('quantity')) }}</p>
                                </div>
                                <div class="sm:text-right">
                                    <p class="text-sm font-bold">₱{{ number_format((float) $transactionItem->total_amount, 2) }}</p>
                                    <span class="text-xs font-bold text-rose-600">View receipt</span>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- On small screens the preview comes first, so choosing a receipt shows it without a long scroll. --}}
        <div class="{{ $selectedTransaction ? 'max-xl:order-first' : '' }} min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:flex xl:min-h-0 xl:flex-col">
            <div class="border-b border-rose-100 pb-4 short:pb-3">
                <p class="text-sm font-bold text-rose-600">Receipt preview</p>
                <h2 class="mt-1 text-xl font-bold">{{ $selectedTransaction?->transaction_no ?? 'No receipt selected' }}</h2>
            </div>

            @if ($selectedTransaction)
                {{-- Not "relative": printing lifts the receipt out of this box, which must not clip it. --}}
                <div class="receipt-preview mt-5 rounded-xl short:mt-3 xl:min-h-0 xl:overflow-y-auto border border-slate-200 bg-slate-50 p-3 sm:p-5">
                    @include('receipts.partials.document', ['transaction' => $selectedTransaction])
                </div>
                <div class="mt-5 flex flex-wrap gap-3 short:mt-3">
                    <x-button icon="printer" data-print-receipt aria-label="Print receipt">Print</x-button>
                    <x-button variant="outline" icon="download" :href="route('receipts.download', $selectedTransaction)" aria-label="Download receipt">Download</x-button>
                </div>
            @else
                <x-empty-state>Choose a transaction to preview its receipt.</x-empty-state>
            @endif
        </div>
    </section>

    @if ($selectedTransaction)
        <script>
            // The chosen receipt may be far down the list, which scrolls inside its card.
            (() => {
                const list = document.querySelector('[data-receipt-list]');
                const chosen = list?.querySelector('[aria-current="true"]');

                if (chosen && (chosen.offsetTop < list.scrollTop || chosen.offsetTop + chosen.offsetHeight > list.scrollTop + list.clientHeight)) {
                    list.scrollTop = chosen.offsetTop - list.clientHeight / 2 + chosen.offsetHeight / 2;
                }
            })();
            document.querySelector('[data-print-receipt]')?.addEventListener('click', () => window.print());
        </script>
    @endif
@endsection
