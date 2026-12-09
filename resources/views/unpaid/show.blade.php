@extends('layouts.app')

@section('title', 'Unpaid Transaction Details - Wear Me Maanyag')
@section('page_title', 'Unpaid Transaction')
@section('page_description', 'Read-only details of a recorded unpaid sale and its payment status.')

@section('header_actions')
    <a
        class="rounded-xl border-2 border-slate-900 bg-white px-4 py-2.5 text-sm font-black text-slate-800 transition hover:bg-slate-900 hover:text-white"
        href="{{ route('unpaid.index', ['tab' => $transaction->payment_status === 'paid' ? 'history' : 'transactions']) }}"
    >
        Back to list
    </a>
@endsection

@section('content')
    @php
        $payment = $transaction->unpaidPayment;
        $manila = fn ($date) => $date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '—';
        $statusLabel = match ($transaction->payment_status) {
            'paid' => 'Paid',
            'partially_paid' => 'Partially Paid',
            default => 'Unpaid',
        };
    @endphp

    <section class="rounded-2xl border-2 border-slate-900 bg-white p-5 shadow-[5px_5px_0_0_#0f172a] sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b-2 border-slate-100 pb-4">
            <div>
                <p class="text-sm font-black uppercase tracking-wide text-rose-500">Sale {{ $transaction->transaction_no }}</p>
                <h2 class="mt-1 text-xl font-black">{{ $transaction->customer_name ?? 'Unknown Customer' }}</h2>
                <p class="mt-1 text-sm font-medium text-slate-500">{{ $transaction->customer_contact ?? 'No contact' }}</p>
            </div>

            <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-black text-slate-700">{{ $statusLabel }}</span>
        </div>

        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-black uppercase tracking-wide text-slate-400">Sales type</dt>
                <dd class="mt-1 font-bold">
                    {{ $transaction->sale_type === 'online' ? 'Online' : 'Walk-In' }}
                    @if ($transaction->online_platform)
                        <span class="text-slate-500">({{ $transaction->online_platform }})</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-black uppercase tracking-wide text-slate-400">Recorded</dt>
                <dd class="mt-1 font-bold">{{ $manila($transaction->transaction_date) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-black uppercase tracking-wide text-slate-400">Settled</dt>
                <dd class="mt-1 font-bold">{{ $manila($payment?->payment_date) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-black uppercase tracking-wide text-slate-400">Delivery address</dt>
                <dd class="mt-1 font-bold">{{ $transaction->delivery_address ?: '—' }}</dd>
            </div>
        </dl>

        <div class="mt-6 overflow-x-auto">
            <table class="w-full min-w-[480px] text-left text-sm">
                <thead class="border-b-2 border-slate-900 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-3 py-3">Item</th>
                        <th class="px-3 py-3">Quantity</th>
                        <th class="px-3 py-3">Unit price</th>
                        <th class="px-3 py-3">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($transaction->items as $item)
                        <tr>
                            <td class="px-3 py-3 font-bold">{{ $item->product?->product_name ?? 'Product unavailable' }}</td>
                            <td class="px-3 py-3">{{ $item->quantity }}</td>
                            <td class="px-3 py-3">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td class="px-3 py-3">₱{{ number_format((float) $item->subtotal, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-6 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-3">
            <div>
                <p class="text-xs font-black uppercase tracking-wide text-slate-400">Total</p>
                <p class="mt-1 text-lg font-black">₱{{ number_format((float) $transaction->total_amount, 2) }}</p>
            </div>
            <div>
                <p class="text-xs font-black uppercase tracking-wide text-slate-400">Paid</p>
                <p class="mt-1 text-lg font-black">₱{{ number_format((float) ($payment?->amount_paid ?? 0), 2) }}</p>
            </div>
            <div>
                <p class="text-xs font-black uppercase tracking-wide text-slate-400">Balance</p>
                <p class="mt-1 text-lg font-black">₱{{ number_format((float) ($payment?->balance ?? 0), 2) }}</p>
            </div>
        </div>
    </section>
@endsection
