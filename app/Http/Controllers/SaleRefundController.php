<?php

namespace App\Http\Controllers;

use App\Models\SaleRefund;
use App\Models\SalesTransaction;
use App\Services\SaleRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaleRefundController extends Controller
{
    public function __invoke(Request $request, SalesTransaction $transaction, SaleRefundService $refunds): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['required', Rule::in(array_keys(SaleRefund::REASONS))],
            'restock' => ['required', 'boolean'],
            'expected_total' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ], [
            'items.required' => 'Choose at least one item to refund.',
            'restock.required' => 'Choose whether the items go back into stock.',
        ]);

        $refund = $refunds->refund(
            $transaction, $validated['items'], $validated['reason'],
            $request->boolean('restock'), (string) $validated['expected_total'], $request->user(),
        );

        return back()->with('status', sprintf('₱%s refunded for sale %s.', number_format((float) $refund->amount, 2), $transaction->transaction_no));
    }
}
