@php
    $payment = $transaction->unpaidPayment;
    $manila = fn ($date) => $date?->copy()?->setTimezone('Asia/Manila')?->format('M d, Y g:i A') ?? '-';
    $money = fn ($value) => 'PHP '.number_format((float) $value, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt {{ $transaction->transaction_no }}</title>
    <style>
        @page { margin: 8pt; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #0f172a; margin: 0; }
        .center { text-align: center; }
        .muted { color: #64748b; }
        .rule { border-top: 1px solid #0f172a; margin: 6pt 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2pt 0; vertical-align: top; }
        .right { text-align: right; }
        .strong { font-weight: bold; }
    </style>
</head>
<body>
    <div class="center">
        <div class="strong" style="font-size: 11pt;">Wear Me Maanyag</div>
        <div class="muted">THRIFT STORE</div>
        <div class="muted">Sales Record</div>
    </div>
    <div class="rule"></div>
    <table>
        <tr><td class="muted">Receipt No.</td><td class="right strong">{{ $transaction->transaction_no }}</td></tr>
        <tr><td class="muted">Date / Time</td><td class="right">{{ $manila($transaction->transaction_date) }}</td></tr>
        <tr><td class="muted">Customer</td><td class="right">{{ $transaction->customer_name ?? '-' }}</td></tr>
        <tr><td class="muted">Sale Type</td><td class="right">{{ $transaction->sale_type === 'walk_in' ? 'Walk-In' : 'Online' }}{{ $transaction->online_platform ? ' / '.$transaction->online_platform : '' }}</td></tr>
    </table>
    <div class="rule"></div>
    <table>
        <thead>
            <tr class="muted"><th align="left">Item</th><th>Qty</th><th class="right">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($transaction->items as $item)
                <tr>
                    <td>{{ $item->product?->product_name ?? 'Product unavailable' }}<br><span class="muted">{{ $money($item->unit_price) }} each</span></td>
                    <td class="center">{{ $item->quantity }}</td>
                    <td class="right">{{ $money($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="rule"></div>
    <table>
        <tr><td class="strong">TOTAL</td><td class="right strong">{{ $money($transaction->total_amount) }}</td></tr>
        @foreach ($transaction->refunds as $refund)
            <tr><td class="muted">Refunded {{ $refund->created_at->copy()->setTimezone('Asia/Manila')->format('M d, Y') }}<br>{{ $refund->itemSummary() }}</td><td class="right">{{ $money($refund->amount) }}</td></tr>
        @endforeach
        <tr><td class="muted">Paid</td><td class="right">{{ $money($payment?->amount_paid ?? 0) }}</td></tr>
        <tr><td class="muted">Balance</td><td class="right">{{ $money($payment?->balance ?? 0) }}</td></tr>
    </table>
    <div class="center strong" style="margin-top: 6pt;">PAID IN FULL</div>
    <div class="center muted">{{ $manila($payment?->payment_date) }}</div>
    <div class="center muted" style="margin-top: 8pt;">{{ app(\App\Services\StoreSettingsService::class)->receiptMessage() }}</div>
    @include('receipts.partials.legal-note')
</body>
</html>
