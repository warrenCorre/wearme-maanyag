<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Services\SaleFormGuard;
use App\Services\UnpaidPaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnpaidPaymentController extends Controller
{
    private const PER_PAGE = 15;

    private const SETTLED_AT_SQL = '(COALESCE((select payment_date from tbl_unpaid_payments where tbl_unpaid_payments.transaction_id = tbl_sales_transactions.id), tbl_sales_transactions.transaction_date))';

    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'tab' => ['nullable', Rule::in(['transactions', 'history', 'cancelled'])],
            'type' => ['nullable', Rule::in(['all', 'online', 'walk_in'])],
            'range' => ['nullable', Rule::in(['custom'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $tab = $filters['tab'] ?? 'transactions';
        $isHistory = $tab === 'history';
        $isCancelled = $tab === 'cancelled';
        $isOwner = $request->user()->role === 'store_owner';

        abort_if(($isHistory || $isCancelled) && ! $isOwner, 403);

        $query = SalesTransaction::query()
            ->with(['user', 'items.product', 'unpaidPayment.updatedBy', 'unpaidPayment.entries.recordedBy', 'unpaidPayment.cancelledBy'])
            ->orderByDesc('transaction_date');

        if ($isCancelled) {
            $query->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)
                ->where('payment_status', SalesTransaction::CANCELLED);
        } elseif ($isHistory) {
            $query->where('payment_status', 'paid')->whereHas('unpaidPayment')
                ->reorder()->orderByRaw(self::SETTLED_AT_SQL.' desc');
        } else {
            $query->whereIn('payment_status', ['unpaid', 'partially_paid']);
        }

        $this->applyFilters($query, $filters, $isHistory, $isOwner);

        $transactions = $query->paginate(self::PER_PAGE)->withQueryString();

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
            'followUps' => $isOwner ? $this->longestWaiting($pendingCount) : collect(),
            'isHistory' => $isHistory,
            'isCancelled' => $isCancelled,
            'filters' => $filters,
            'filterErrors' => $filterErrors,
            'pendingCount' => $pendingCount,
            'pendingBalance' => $pendingBalance,
            'isOwner' => $isOwner,
        ]);
    }

    /**
     * The unpaid sales that have waited longest, for the Store Owner to follow up first.
     *
     * @return Collection<int, array{id: int, name: string, wait: string, balance: float, page: int}>
     */
    private function longestWaiting(int $pendingCount): Collection
    {
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();

        return SalesTransaction::query()
            ->with('unpaidPayment')
            ->whereIn('payment_status', ['unpaid', 'partially_paid'])
            ->orderBy('transaction_date')
            ->limit(3)
            ->get()
            ->map(function (SalesTransaction $sale, int $index) use ($today, $pendingCount): array {
                $days = (int) CarbonImmutable::instance($sale->transaction_date)->setTimezone('Asia/Manila')->startOfDay()->diffInDays($today);

                return [
                    'id' => $sale->id,
                    'name' => $sale->customer_name ?? 'Unknown customer',
                    'wait' => $days < 1 ? 'Today' : $days.($days === 1 ? ' day' : ' days'),
                    'balance' => (float) ($sale->unpaidPayment?->balance ?? 0),
                    // The list runs newest first, so the longest wait is on its last page.
                    'page' => intdiv(max(0, $pendingCount - 1 - $index), self::PER_PAGE) + 1,
                ];
            })
            ->toBase();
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
        $heightPoints = 330 + ($transaction->items->count() * 42) + ($transaction->refunds->count() * 48);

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

        return $transaction->load(['user', 'items.product', 'unpaidPayment', 'refunds.items.product']);
    }

    /**
     * @param  Builder<SalesTransaction>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, bool $isHistory, bool $isOwner = true): void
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

            $query->where(function (Builder $query) use ($like, $isOwner) {
                $query->where('customer_name', 'like', $like)
                    ->when($isOwner, fn (Builder $query) => $query->orWhere('customer_contact', 'like', $like))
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

        $categories = $products->pluck('category')->filter()->unique('id')->sortBy('category_name')->values();

        return view('unpaid.create', compact('products', 'categories'));
    }

    public function store(Request $request, UnpaidPaymentService $unpaidPaymentService, SaleFormGuard $saleForms): RedirectResponse
    {
        $validated = $request->validate([
            'form_key' => ['nullable', 'uuid'],
            'sale_type' => ['required', Rule::in(['walk_in', 'online'])],
            'online_platform' => [
                'nullable',
                'required_if:sale_type,online',
                'string',
                'max:50',
                Rule::in(['TikTok', 'Facebook']),
            ],

            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => [
                'required',
                'integer',
                Rule::exists('tbl_products', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'products.*.expected_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99'],

            'customer_name' => ['required', 'string', 'max:150'],
            'customer_contact' => ['required', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'amount_paid' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ], [], [
            'products.*.product_id' => 'product',
            'products.*.quantity' => 'quantity',
            'customer_contact' => 'contact number',
            'online_platform' => 'online platform',
        ]);

        ['sale' => $transaction, 'repeated' => $repeated] = $saleForms->record(
            $validated, $validated['products'], Auth::user(),
            fn (): SalesTransaction => $unpaidPaymentService->recordPendingItems($validated, Auth::user()),
        );

        return redirect()->route('unpaid.index')
            ->with(
                'status',
                "Unpaid transaction for {$this->customerLabel($request, $transaction->customer_name)} "
                    .($repeated ? 'was already recorded, so it was not saved twice.' : 'recorded successfully.')
            );
    }

    public function updatePayment(Request $request, UnpaidPayment $unpaidPayment, UnpaidPaymentService $unpaidPaymentService): RedirectResponse
    {
        $validated = $request->validate([
            'amount_paid' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ]);

        $payment = $unpaidPaymentService->updateCumulativePayment(
            $unpaidPayment,
            (int) round(((float) $validated['amount_paid']) * 100),
            Auth::user(),
        );

        $customer = $this->customerLabel($request, $payment->salesTransaction->customer_name);

        return redirect()->route('unpaid.index')
            ->with('status', $payment->status === 'settled'
                ? "Payment for {$customer} is settled."
                : "Payment for {$customer} was updated.");
    }

    public function updateTransaction(
        Request $request,
        SalesTransaction $transaction,
        UnpaidPaymentService $unpaidPaymentService
    ): RedirectResponse {
        $isOwner = $request->user()->role === 'store_owner';
        $customerRule = $isOwner ? 'required' : 'nullable';

        $validated = $request->validate([
            'customer_name' => [$customerRule, 'string', 'max:150'],
            'customer_contact' => [$customerRule, 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:255'],

            'products' => [$isOwner ? 'nullable' : 'prohibited', 'array'],
            'products.*.product_id' => [
                'required',
                'integer',
                Rule::exists('tbl_products', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],

            'amount_paid' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99', 'required_without:expected_amount_paid'],
            'expected_amount_paid' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99', 'required_without:amount_paid', 'required_with:payment_amount'],
            'payment_amount' => ['nullable', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
        ], [], [
            'products.*.product_id' => 'product',
            'products.*.quantity' => 'quantity',
            'customer_contact' => 'contact number',
            'online_platform' => 'online platform',
        ]);

        if (! $isOwner) {
            $validated['customer_name'] = $transaction->customer_name;
            $validated['customer_contact'] = $transaction->customer_contact;
            $validated['delivery_address'] = $transaction->delivery_address;
        }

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
                "Unpaid transaction for {$this->customerLabel($request, $updatedTransaction->customer_name)} updated successfully."
            );
    }

    public function cancel(Request $request, SalesTransaction $transaction, UnpaidPaymentService $unpaidPaymentService): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(SalesTransaction::CANCEL_REASONS))],
        ], [], ['reason' => 'cancellation reason']);

        $cancelled = $unpaidPaymentService->cancel($transaction, $validated['reason'], $request->user());

        return redirect()->route('unpaid.index')
            ->with('status', "Sale {$cancelled->transaction_no} was cancelled and its items are back in stock.");
    }

    /**
     * The Owner sees the full customer name; a Cashier sees the first name and last initial, as on the list.
     */
    private function customerLabel(Request $request, ?string $name): string
    {
        if ($request->user()->role === 'store_owner') {
            return (string) $name;
        }

        $parts = preg_split('/\s+/u', trim((string) $name)) ?: [];

        if ($parts === [] || $parts[0] === '') {
            return 'the customer';
        }

        return count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $parts[0];
    }
}
