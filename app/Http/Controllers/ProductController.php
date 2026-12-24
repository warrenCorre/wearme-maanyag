<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\StoreActivityRecorder;
use App\Services\StoreSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    /** How many times a new product may look for a free automatic code when several people save at once. */
    private const CODE_ATTEMPTS = 5;

    public function __construct(private StoreActivityRecorder $activities) {}

    public function index(Request $request): View
    {
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', Rule::in(['all', 'available', 'low_stock', 'out_of_stock', 'needs_restock'])],
            'range' => ['nullable', Rule::in(['custom'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $filterErrors = $validator->errors();
        $filters = $validator->fails() ? [] : $validator->validated();
        $activeStatus = $filters['status'] ?? 'all';
        $isCustomRange = ($filters['range'] ?? null) === 'custom';

        $query = Product::with('category')->where('status', 'active');
        $this->applyProductFilters($query, $filters, $activeStatus, $isCustomRange);

        $products = $query->orderBy('product_name')->paginate(15)->withQueryString();

        $activeProducts = Product::where('status', 'active');
        $availableCount = (clone $activeProducts)->whereColumn('quantity', '>', 'low_stock_threshold')->count();
        $lowStockCount = (clone $activeProducts)->whereColumn('quantity', '<=', 'low_stock_threshold')->count();

        $outOfStockCount = (clone $activeProducts)->where('quantity', '<=', 0)->count();

        $collectionLabels = Product::where('status', 'active')
            ->whereNotNull('collection_date')
            ->distinct()
            ->orderBy('collection_date')
            ->pluck('collection_date')
            ->values()
            ->mapWithKeys(fn ($date, int $index) => [
                $date->toDateString() => Number::ordinal($index + 1).' Collection',
            ]);

        $baseQuery = array_filter(['q' => $filters['q'] ?? null], fn ($value) => $value !== null && $value !== '');

        return view('products.index', compact(
            'products', 'availableCount', 'lowStockCount', 'outOfStockCount', 'filters', 'filterErrors',
            'activeStatus', 'isCustomRange', 'collectionLabels', 'baseQuery'
        ));
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyProductFilters($query, array $filters, string $activeStatus, bool $isCustomRange): void
    {
        match ($activeStatus) {
            'available' => $query->whereColumn('quantity', '>', 'low_stock_threshold'),
            'low_stock' => $query->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'low_stock_threshold'),
            'out_of_stock' => $query->where('quantity', '<=', 0),
            'needs_restock' => $query->whereColumn('quantity', '<=', 'low_stock_threshold'),
            default => null,
        };

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function ($inner) use ($like): void {
                $inner->whereRaw("product_name like ? escape '!'", [$like])
                    ->orWhereRaw("product_code like ? escape '!'", [$like])
                    ->orWhereHas('category', fn ($category) => $category->whereRaw("category_name like ? escape '!'", [$like]));
            });
        }

        if ($isCustomRange) {
            if (! empty($filters['from'])) {
                $query->whereDate('collection_date', '>=', $filters['from']);
            }
            if (! empty($filters['to'])) {
                $query->whereDate('collection_date', '<=', $filters['to']);
            }
        }
    }

    public function archiveIndex(): View
    {
        $products = Product::onlyTrashed()
            ->with('category')
            ->orderByDesc('deleted_at')
            ->get();

        return view('products.archive', compact('products'));
    }

    public function create(StoreSettingsService $settings): View
    {
        return view('products.form', [
            'product' => new Product(['low_stock_threshold' => $settings->defaultLowStockThreshold()]),
            'categories' => $this->activeCategories(),
            'nextCode' => Product::nextCode(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // The code is still the one the form filled in, so the system may move it to the next free number.
        $hasAutomaticCode = $request->filled('product_code') && $request->input('product_code') === $request->input('suggested_code');
        $validated = $this->validateProduct($request, hasAutomaticCode: $hasAutomaticCode);
        $validated['image'] = $request->file('image')->store('products', 'public');
        $validated['status'] = 'active';
        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        $product = $this->createProduct($validated, $hasAutomaticCode);

        // Items from one collection usually share these, so the next form starts with them filled in.
        if ($request->boolean('add_another')) {
            return redirect()->route('products.create')
                ->withInput($request->only(['category_id', 'collection_date', 'low_stock_threshold']))
                ->with('status', "{$product->product_name} was added as {$product->product_code}. You can add the next one now.");
        }

        return redirect()->route('products.index')
            ->with('status', "{$product->product_name} was added as {$product->product_code}.");
    }

    /**
     * Save a new product. When somebody else took its automatic code first, it gets the next free one. When the
     * product holding that code has the same name, the same form was sent twice, so nothing more is added.
     *
     * @param  array<string, mixed>  $validated
     */
    private function createProduct(array $validated, bool $hasAutomaticCode): Product
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($validated): Product {
                    $product = Product::create($validated);
                    $this->activities->record('product_created', 'product', $product->id, (int) Auth::id());

                    return $product;
                });
            } catch (UniqueConstraintViolationException) {
                $code = $validated['product_code'];
                $isSameProduct = Product::withTrashed()->where('product_code', $code)->value('product_name') === $validated['product_name'];

                if (! $hasAutomaticCode || $isSameProduct || $attempt >= self::CODE_ATTEMPTS) {
                    Storage::disk('public')->delete($validated['image']);

                    throw ValidationException::withMessages([
                        'product_code' => $isSameProduct
                            ? "{$validated['product_name']} was already added as {$code}. To add another one like it, type a different code."
                            : 'The product code has already been taken.',
                    ]);
                }

                $validated['product_code'] = Product::nextCode();
            }
        }
    }

    public function edit(Product $product): View
    {
        return view('products.form', [
            'product' => $product,
            'categories' => $this->activeCategories(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $this->validateProduct($request, $product);
        $oldImage = $product->image;

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('products', 'public');
        } else {
            unset($validated['image']);
        }

        $validated['updated_by'] = Auth::id();
        DB::transaction(function () use ($product, $validated): void {
            $product->update($validated);
            if ($product->wasChanged([
                'product_code', 'product_name', 'category_id', 'description', 'collection_date',
                'price', 'quantity', 'low_stock_threshold', 'image',
            ])) {
                $this->activities->record('product_updated', 'product', $product->id, (int) Auth::id());
            }
        });

        if (isset($validated['image']) && $oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        return redirect()->route('products.index')
            ->with('status', 'Product updated successfully.');
    }

    public function archive(Product $product): RedirectResponse
    {
        if ($product->status !== 'active') {
            return back()->withErrors([
                'product' => 'Only active products can be archived.',
            ]);
        }

        DB::transaction(function () use ($product): void {
            $product->update([
                'status' => 'archived',
                'updated_by' => Auth::id(),
            ]);
            $product->delete();
            $this->activities->record('product_archived', 'product', $product->id, (int) Auth::id());
        });

        return redirect()->route('products.index')
            ->with('status', 'Product moved to the Archive.');
    }

    public function restore(int $productId): RedirectResponse
    {
        $product = Product::withTrashed()->findOrFail($productId);

        if (! $product->trashed()) {
            return back()->withErrors([
                'product' => 'Only archived products can be restored.',
            ]);
        }

        DB::transaction(function () use ($product): void {
            $product->restore();
            $product->update([
                'status' => 'active',
                'updated_by' => Auth::id(),
            ]);
            $this->activities->record('product_restored', 'product', $product->id, (int) Auth::id());
        });

        return redirect()->route('products.archive.index')
            ->with('status', 'Product restored successfully.');
    }

    public function permanentDelete(int $productId): RedirectResponse
    {
        $product = Product::withTrashed()->findOrFail($productId);

        if (! $product->trashed()) {
            return back()->withErrors([
                'product' => 'Only archived products can be permanently removed.',
            ]);
        }

        if ($product->salesTransactionItems()->exists() || $product->saleRefundItems()->exists() || $product->inventoryAdjustments()->exists()) {
            return back()->withErrors([
                'product' => 'This product cannot be permanently removed because it has sales or stock-adjustment history.',
            ]);
        }

        $image = $product->image;
        DB::transaction(function () use ($product): void {
            $this->activities->record('product_deleted', 'product', $product->id, (int) Auth::id());
            $product->forceDelete();
        });

        if ($image) {
            Storage::disk('public')->delete($image);
        }

        return redirect()->route('products.archive.index')
            ->with('status', 'Product permanently removed.');
    }

    private function activeCategories()
    {
        return Category::where('status', 'active')
            ->orderBy('category_name')
            ->get();
    }

    private function validateProduct(Request $request, ?Product $product = null, bool $hasAutomaticCode = false): array
    {
        $imageRule = $product?->exists
            ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']
            : ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];

        $validated = $request->validate([
            'product_code' => [
                'required',
                'string',
                'max:50',
                // An automatic code that is taken moves to the next one while saving.
                ...($hasAutomaticCode ? [] : [Rule::unique('tbl_products', 'product_code')->ignore($product?->id)]),
            ],
            'product_name' => ['required', 'string', 'max:150'],
            'category_id' => [
                'required',
                Rule::exists('tbl_categories', 'id')->where(function ($query) {
                    $query->where('status', 'active');
                }),
            ],
            'description' => ['required', 'string', 'max:2000'],
            'collection_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today('Asia/Manila')->toDateString()],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'quantity' => $product?->exists
                ? ['prohibited']
                : ['required', 'integer', 'min:0', 'max:100000'],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'image' => $imageRule,
        ], [], [
            'category_id' => 'category',
            'product_code' => 'product code',
            'low_stock_threshold' => 'low-stock alert',
            'image' => 'product photo',
        ]);

        if ($product?->exists) {
            unset($validated['quantity']);
        }

        return $validated;
    }
}
