@extends('layouts.app')

@section('title', 'Receipt Generation - Wear Me Maanyag')
@section('soft_nav', route('receipts.index', absolute: false))
@section('page_title', 'Receipt Generation')
@section('page_description', 'Select a completed transaction, preview its receipt, then print or download it.')

@section('header_actions')
    <x-button variant="outline" icon="arrow-left" :href="auth()->user()->role === 'store_owner' ? route('sales') : route('sales.create')" aria-label="Back to sales">Back</x-button>
@endsection

@section('content')
    <section class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(360px,0.9fr)]">
        <div class="rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6">
            <div class="border-b border-rose-100 pb-4">
                <p class="text-sm font-bold text-rose-600">Receipt history</p>
                <h2 class="mt-1 text-xl font-bold">Recent transactions</h2>
            </div>

            @if ($transactions->isEmpty())
                <x-empty-state>No paid transactions are available for receipt generation yet.</x-empty-state>
            @else
                <div class="mt-5 space-y-3">
                    @foreach ($transactions as $transactionItem)
                        <a class="block rounded-xl border-2 px-4 py-3 transition {{ $selectedTransaction?->id === $transactionItem->id ? 'border-rose-500 bg-rose-50' : 'border-slate-200 hover:border-rose-300 hover:bg-rose-50/40' }}" href="{{ route('receipts.index', ['transaction' => $transactionItem]) }}">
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
        <div class="{{ $selectedTransaction ? 'max-xl:order-first' : '' }} min-w-0 rounded-3xl border border-rose-100 bg-surface p-5 shadow-card sm:p-6 xl:sticky xl:top-6 xl:self-start">
            <div class="border-b border-rose-100 pb-4">
                <p class="text-sm font-bold text-rose-600">Receipt preview</p>
                <h2 class="mt-1 text-xl font-bold">{{ $selectedTransaction?->transaction_no ?? 'No receipt selected' }}</h2>
            </div>

            @if ($selectedTransaction)
                <div class="receipt-preview mt-5 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-5">
                    @include('receipts.partials.document', ['transaction' => $selectedTransaction])
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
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
            document.querySelector('[data-print-receipt]')?.addEventListener('click', () => window.print());
        </script>
    @endif
@endsection
