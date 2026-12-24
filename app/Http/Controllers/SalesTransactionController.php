<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Services\QuickPickService;
use App\Services\SaleFormGuard;
use App\Services\SalesTransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesTransactionController extends Controller
{
    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'range' => ['nullable', Rule::in(['all', 'today', 'week', 'month', 'custom', 'refunded'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $activeRange = $filters['range'] ?? 'all';
        $now = CarbonImmutable::now('Asia/Manila');

        // Fully refunded sales stay visible here, but no money figure on the page counts them.
        $query = SalesTransaction::query()->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)->where('payment_status', '!=', SalesTransaction::CANCELLED);
        $this->applyRange($query, $activeRange, $filters, $now);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($inner) use ($like): void {
                $inner->whereRaw("transaction_no like ? escape '!'", [$like])
                    ->orWhereRaw("online_platform like ? escape '!'", [$like])
                    ->orWhereHas('user', fn ($user) => $user->whereRaw("name like ? escape '!'", [$like]))
                    ->orWhereHas('items.product', fn ($product) => $product->whereRaw("product_name like ? escape '!'", [$like]))
                    ->orWhereHas('refunds.items.product', fn ($product) => $product->whereRaw("product_name like ? escape '!'", [$like]));
            });
        }

        $summary = (clone $query)->where('payment_status', '!=', SalesTransaction::REFUNDED)->selectRaw('COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total')->first();
        $averageSale = $summary->count > 0 ? (float) $summary->total / (int) $summary->count : 0.0;

        $todayTotal = (float) SalesTransaction::query()
            ->where('transaction_date', '>=', $now->startOfDay()->utc())
            ->where('transaction_date', '<', $now->addDay()->startOfDay()->utc())
            ->sum('total_amount');
        $weekTotal = (float) SalesTransaction::query()
            ->where('transaction_date', '>=', $now->startOfWeek(CarbonImmutable::MONDAY)->utc())
            ->where('transaction_date', '<', $now->addWeek()->startOfWeek(CarbonImmutable::MONDAY)->utc())
            ->sum('total_amount');

        $transactions = $query->with(['items.product', 'user', 'unpaidPayment', 'refunds.items.product', 'refunds.refundedBy'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $filteredCount = $transactions->total();

        $baseQuery = array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== '');

        return view('sales.index', compact(
            'transactions', 'filters', 'filterErrors', 'activeRange', 'baseQuery',
            'filteredCount', 'averageSale', 'todayTotal', 'weekTotal'
        ));
    }

    /**
     * @param  Builder<SalesTransaction>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyRange($query, string $range, array $filters, CarbonImmutable $now): void
    {
        $start = null;
        $end = null;

        switch ($range) {
            case 'today':
                $start = $now->startOfDay();
                $end = $start->addDay();
                break;
            case 'week':
                $start = $now->startOfWeek(CarbonImmutable::MONDAY);
                $end = $start->addWeek();
                break;
            case 'month':
                $start = $now->startOfMonth();
                $end = $start->addMonthNoOverflow();
                break;
            case 'refunded':
                $query->whereHas('refunds');
                break;
            case 'custom':
                if (! empty($filters['from'])) {
                    $start = CarbonImmutable::parse($filters['from'], 'Asia/Manila')->startOfDay();
                }
                if (! empty($filters['to'])) {
                    $end = CarbonImmutable::parse($filters['to'], 'Asia/Manila')->addDay()->startOfDay();
                }
                break;
        }

        if ($start) {
            $query->where('transaction_date', '>=', $start->utc());
        }
        if ($end) {
            $query->where('transaction_date', '<', $end->utc());
        }
    }

    public function create(Request $request, QuickPickService $quickPicks): View
    {
        $products = Product::with('category')
            ->where('status', 'active')
            ->where('quantity', '>', 0)
            ->orderBy('product_name')
            ->get();

        $categories = $products->pluck('category')->filter()->unique('id')->sortBy('category_name')->values();

        $recordedSale = null;
        if (is_int($recordedId = $request->session()->get('recorded_sale'))) {
            $recordedSale = SalesTransaction::query()->where('payment_status', 'paid')->find($recordedId);
        }

        $picks = $quickPicks->for($request->user(), $products);

        return view('sales.create', compact('products', 'categories', 'recordedSale', 'picks'));
    }

    public function store(Request $request, SalesTransactionService $salesTransactionService, SaleFormGuard $saleForms): RedirectResponse
    {
        $validated = $request->validate([
            'form_key' => ['nullable', 'uuid'],
            'sale_type' => ['required', Rule::in(['walk_in', 'online'])],
            'online_platform' => ['nullable', 'required_if:sale_type,online', 'string', 'max:50', Rule::in(['TikTok', 'Facebook'])],
            'payment_status' => ['required', Rule::in(['paid'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'nullable',
                'integer',
                Rule::exists('tbl_products', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'items.*.quantity' => ['nullable', 'required_with:items.*.product_id', 'integer', 'min:1', 'max:100000'],
            'items.*.expected_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'customer_name' => ['nullable', 'required_if:sale_type,online', 'exclude_unless:sale_type,online', 'string', 'max:150'],
            'customer_contact' => ['nullable', 'required_if:sale_type,online', 'exclude_unless:sale_type,online', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'required_if:sale_type,online', 'exclude_unless:sale_type,online', 'string', 'max:255'],
        ], [], [
            'items' => 'items',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
            'online_platform' => 'online platform',
            'customer_contact' => 'contact number',
            'delivery_address' => 'delivery address',
        ]);

        ['sale' => $transaction, 'repeated' => $repeated] = $saleForms->record(
            $validated, $validated['items'], Auth::user(),
            fn (): SalesTransaction => $salesTransactionService->createPaidSale($validated, Auth::user()),
        );

        return redirect()->route('sales.create')
            ->with('recorded_sale', $transaction->id)
            ->with('status', $repeated
                ? "Sale {$transaction->transaction_no} was already recorded, so it was not saved twice."
                : "Sale {$transaction->transaction_no} recorded successfully.");
    }
}
