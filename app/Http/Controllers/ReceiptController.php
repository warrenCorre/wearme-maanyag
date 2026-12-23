<?php

namespace App\Http\Controllers;

use App\Models\SalesTransaction;
use App\Services\BackLinkService;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function index(Request $request, ReceiptService $receiptService, BackLinkService $backLink, ?SalesTransaction $transaction = null): View
    {
        $transactions = $receiptService->recentPaidTransactions();
        $selectedTransaction = $transaction
            ? $receiptService->paidTransaction($transaction)
            : $transactions->first();

        $back = $backLink->for($request, $request->user()->isStoreOwner() ? ['sales', 'sales.create'] : ['sales.create']);

        return view('receipts.index', compact('transactions', 'selectedTransaction', 'back'));
    }

    public function download(SalesTransaction $transaction, ReceiptService $receiptService): Response
    {
        $transaction = $receiptService->paidTransaction($transaction);
        $html = view('receipts.download', compact('transaction'))->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="receipt-'.$transaction->transaction_no.'.html"');
    }
}
