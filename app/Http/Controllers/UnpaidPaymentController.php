<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Services\UnpaidPaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnpaidPaymentController extends Controller
{
    private const SETTLED_AT_SQL = '(COALESCE((select payment_date from tbl_unpaid_payments where tbl_unpaid_payments.transaction_id = tbl_sales_transactions.id), tbl_sales_transactions.transaction_date))';

    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'tab' => ['nullable', Rule::in(['transactions', 'history'])],
            'type' => ['nullable', Rule::in(['all', 'online', 'walk_in'])],
            'range' => ['nullable', Rule::in(['custom'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $isHistory = ($filters['tab'] ?? 'transactions') === 'history';

        $query = SalesTransaction::query()
            ->with(['user', 'items.product', 'unpaidPayment.updatedBy', 'unpaidPayment.entries.recordedBy'])
            ->orderByDesc('transaction_date');

        if ($isHistory) {
            $query->where('payment_status', 'paid')->whereHas('unpaidPayment')
                ->reorder()->orderByRaw(self::SETTLED_AT_SQL.' desc');
        } else {
            $query->whereIn('payment_status', ['unpaid', 'partially_paid']);
        }

        $this->applyFilters($query, $filters, $isHistory);

        $transactions = $query->paginate(15)->withQueryString();

        $pendingCount = SalesTransaction::query()
            ->whereIn('payment_status', ['unpaid', 'partially_paid'])
            ->count();

        $pendingBalance = (float) UnpaidPayment::query()
            ->whereHas('salesTransaction', function ($query) {
                $query->whereIn('payment_status', ['unpaid', 'partially_paid']);
            })
            ->sum('balance');

        return view('unpaid.index', [
            'transactions' => $transactions,
            'isHistory' => $isHistory,
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'pendingCount' => $pendingCount,
            'pendingBalance' => $pendingBalance,
        ]);
    }

    public function receipt(SalesTransaction $transaction): View
    {
        return view('unpaid.receipt', ['transaction' => $this->settledTransaction($transaction)]);
    }

    public function receiptPdf(Request $request, SalesTransaction $transaction): Response
    {
        $transaction = $this->settledTransaction($transaction);
        $widthMillimetres = $request->query('width') === '58' ? 58 : 80;
        $widthPoints = $widthMillimetres * 72 / 25.4;
        $heightPoints = 330 + ($transaction->items->count() * 42);

        return Pdf::loadView('unpaid.receipt-pdf', ['transaction' => $transaction])
            ->setPaper([0, 0, $widthPoints, $heightPoints])
            ->download('receipt-'.$transaction->transaction_no.'.pdf');
    }

    private function settledTransaction(SalesTransaction $transaction): SalesTransaction
    {
        abort_unless(
            $transaction->payment_status === 'paid' && $transaction->unpaidPayment()->exists(),
            404
        );

        return $transaction->load(['user', 'items.product', 'unpaidPayment']);
    }

    /**
     * @param  Builder<SalesTransaction>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, bool $isHistory): void
    {
        $type = $filters['type'] ?? 'all';

        if (in_array($type, ['online', 'walk_in'], true)) {
            $query->where('sale_type', $type);
        }

        $dateColumn = $isHistory ? self::SETTLED_AT_SQL : 'transaction_date';

        if (! empty($filters['from'])) {
            $query->whereRaw(
                $dateColumn.' >= ?',
                [CarbonImmutable::createFromFormat('Y-m-d', $filters['from'], 'Asia/Manila')->startOfDay()->utc()->toDateTimeString()]
            );
        }

        if (! empty($filters['to'])) {
            $query->whereRaw(
                $dateColumn.' <= ?',
                [CarbonImmutable::createFromFormat('Y-m-d', $filters['to'], 'Asia/Manila')->endOfDay()->utc()->toDateTimeString()]
            );
        }

        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $like = '%'.addcslashes($term, '\\%_').'%';

            $query->where(function (Builder $query) use ($like) {
                $query->where('customer_name', 'like', $like)
                    ->orWhere('customer_contact', 'like', $like)
                    ->orWhereHas('items.product', function (Builder $query) use ($like) {
                        $query->where('product_name', 'like', $like);
                    });
            });
        }
    }

    public function create(): View
    {
        $products = Product::with('category')
            ->where('status', 'active')
            ->where('quantity', '>', 0)
            ->orderBy('product_name')
            ->get();

        return view('unpaid.create', compact('products'));
    }

    public function store(Request $request, UnpaidPaymentService $unpaidPaymentService): RedirectResponse
    {
        $validated = $request->validate([
            'sale_type' => ['required', Rule::in(['walk_in', 'online'])],
            'online_platform' => [
                'nullable',
                'required_if:sale_type,online',
                'string',
                'max:50',
                Rule::in(['TikTok', 'Facebook', 'Messenger']),
            ],

            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => [
                'required',
                'integer',
                Rule::exists('tbl_products', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'products.*.quantity' => ['required', 'integer', 'min:1'],

            'customer_name' => ['required', 'string', 'max:150'],
            'customer_contact' => ['required', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'amount_paid' => ['required', 'numeric', 'min:0'],
        ], [], [
            'products.*.product_id' => 'product',
            'products.*.quantity' => 'quantity',
            'customer_contact' => 'contact number',
            'online_platform' => 'online platform',
        ]);

        $transaction = $unpaidPaymentService->recordPendingItems(
            $validated,
            Auth::user()
        );

        return redirect()->route('unpaid.index')
            ->with(
                'status',
                "Unpaid transaction for {$transaction->customer_name} recorded successfully."
            );
    }

    public function updatePayment(Request $request, UnpaidPayment $unpaidPayment, UnpaidPaymentService $unpaidPaymentService): RedirectResponse
    {
        $validated = $request->validate([
            'amount_paid' => ['required', 'numeric', 'min:0'],
        ]);

        $payment = $unpaidPaymentService->updateCumulativePayment(
            $unpaidPayment,
            (int) round(((float) $validated['amount_paid']) * 100),
            Auth::user(),
        );

        return redirect()->route('unpaid.index')
            ->with('status', $payment->status === 'settled'
                ? "Payment for {$payment->salesTransaction->customer_name} is settled."
                : "Payment for {$payment->salesTransaction->customer_name} was updated.");
    }

    public function updateTransaction(
        Request $request,
        SalesTransaction $transaction,
        UnpaidPaymentService $unpaidPaymentService
    ): RedirectResponse {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_contact' => ['required', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:255'],

            'products' => ['nullable', 'array'],
            'products.*.product_id' => [
                'required',
                'integer',
                Rule::exists('tbl_products', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'products.*.quantity' => ['required', 'integer', 'min:1'],

            'amount_paid' => ['nullable', 'numeric', 'min:0', 'required_without:expected_amount_paid'],
            'expected_amount_paid' => ['nullable', 'numeric', 'min:0', 'required_without:amount_paid', 'required_with:payment_amount'],
            'payment_amount' => ['nullable', 'numeric', 'min:0.01'],
        ], [], [
            'products.*.product_id' => 'product',
            'products.*.quantity' => 'quantity',
            'customer_contact' => 'contact number',
            'online_platform' => 'online platform',
        ]);

        if (isset($validated['payment_amount'])) {
            unset($validated['amount_paid']);
        } else {
            unset($validated['payment_amount']);
            $validated['amount_paid'] ??= $validated['expected_amount_paid'];
        }

        $updatedTransaction = $unpaidPaymentService->updateTransaction(
            $transaction,
            $validated,
            Auth::user()
        );

        return redirect()
            ->route('unpaid.index')
            ->with(
                'status',
                "Unpaid transaction for {$updatedTransaction->customer_name} updated successfully."
            );
    }
}
