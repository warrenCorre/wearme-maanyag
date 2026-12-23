<?php

namespace App\Services\Assistant;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\UnpaidPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only store figures for Maanyag's quick answers.
 *
 * Every period is a Philippine-time window with an exclusive end. Sales figures count all recorded
 * sales that are not cancelled, the same way the Reports page does.
 */
class AssistantStoreFactsService
{
    private const SELLING_WINDOW_DAYS = 30;

    /** A product collected this recently has not had a fair chance to sell yet. */
    private const NEW_PRODUCT_DAYS = 14;

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, running: bool}
     */
    public function window(string $period, CarbonImmutable $now): array
    {
        $today = $now->setTimezone('Asia/Manila')->startOfDay();
        $tomorrow = $today->addDay();
        $week = $today->startOfWeek(CarbonImmutable::MONDAY);

        if (str_starts_with($period, 'day:')) {
            $day = CarbonImmutable::parse(substr($period, 4), 'Asia/Manila')->startOfDay();

            return ['start' => $day, 'end' => $day->addDay(), 'running' => $day->equalTo($today)];
        }

        if (preg_match('/^month:(\d{1,2})(?::(\d{4}))?$/', $period, $month) === 1) {
            $start = CarbonImmutable::create((int) ($month[2] ?? $today->year), (int) $month[1], 1, 0, 0, 0, 'Asia/Manila');

            // A month without a year is its most recent occurrence.
            if (! isset($month[2]) && $start->greaterThan($today)) {
                $start = $start->subYear();
            }

            $running = $start->isSameMonth($today);

            return ['start' => $start, 'end' => $running ? $tomorrow : $start->addMonth(), 'running' => $running];
        }

        if (preg_match('/^range:(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/', $period, $range) === 1) {
            $end = CarbonImmutable::parse($range[2], 'Asia/Manila')->addDay()->min($tomorrow);

            return ['start' => CarbonImmutable::parse($range[1], 'Asia/Manila'), 'end' => $end, 'running' => $end->equalTo($tomorrow)];
        }

        [$start, $end, $running] = match ($period) {
            'today' => [$today, $tomorrow, true],
            'yesterday' => [$today->subDay(), $today, false],
            'this_week' => [$week, $tomorrow, true],
            'last_week' => [$week->subWeek(), $week, false],
            'last_month' => [$today->startOfMonth()->subMonthNoOverflow(), $today->startOfMonth(), false],
            'this_year' => [$today->startOfYear(), $tomorrow, true],
            'last_year' => [$today->startOfYear()->subYear(), $today->startOfYear(), false],
            'last_7_days' => [$tomorrow->subDays(7), $tomorrow, true],
            'last_30_days' => [$tomorrow->subDays(30), $tomorrow, true],
            'last_90_days' => [$tomorrow->subDays(90), $tomorrow, true],
            default => [$today->startOfMonth(), $tomorrow, true],
        };

        return ['start' => $start, 'end' => $end, 'running' => $running];
    }

    /**
     * The fair window to compare with: the period before, cut to the same number of days while
     * the current one is still running.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, running: bool}
     */
    public function previousWindow(string $period, CarbonImmutable $now): array
    {
        $current = $this->window($period, $now);
        $days = (int) round($current['start']->diffInDays($current['end']));
        $start = match ($period) {
            'this_month', 'last_month' => $current['start']->subMonthNoOverflow(),
            str_starts_with($period, 'month:') ? $period : null => $current['start']->subMonthNoOverflow(),
            'this_year', 'last_year' => $current['start']->subYear(),
            default => $current['start']->subDays(in_array($period, ['this_week', 'last_week'], true) || str_starts_with($period, 'day:') ? 7 : $days),
        };
        $end = $current['running'] || str_starts_with($period, 'day:') ? $start->addDays($days) : $current['start'];

        return ['start' => $start, 'end' => $end->min($current['start']), 'running' => false];
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @return array{count: int, total: float, average: float}
     */
    public function sales(array $window, ?string $channel = null): array
    {
        $row = $this->salesWithin($window, $channel)
            ->selectRaw('COUNT(*) as sale_count, COALESCE(SUM(total_amount), 0) as sale_total')
            ->first();
        $count = (int) $row->sale_count;
        $total = (float) $row->sale_total;

        return ['count' => $count, 'total' => $total, 'average' => $count > 0 ? round($total / $count, 2) : 0.0];
    }

    /**
     * The day with the highest (or lowest) recorded sales, or null when nothing was sold.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @return array{date: CarbonImmutable, count: int, total: float, days: int}|null
     */
    public function bestDay(array $window, ?string $channel = null, bool $lowest = false): ?array
    {
        $days = $this->salesByDay($window, $channel)->sortBy([['sale_total', $lowest ? 'asc' : 'desc'], ['sale_day', 'desc']])->values();

        if ($days->isEmpty()) {
            return null;
        }

        $best = $days->first();

        return [
            'date' => CarbonImmutable::parse($best->sale_day, 'Asia/Manila'),
            'count' => (int) $best->sale_count,
            'total' => (float) $best->sale_total,
            'days' => $days->count(),
        ];
    }

    /**
     * Average sales per weekday, strongest first. Days without a sale count as zero, starting from
     * the first sale in the window so an empty start does not pull every average down.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @return array{window: array{start: CarbonImmutable, end: CarbonImmutable, running: bool}, count: int, weekdays: list<array{weekday: int, count: int, average: float}>, weekend: float, weekday: float}|null
     */
    public function byWeekday(array $window, ?string $channel = null): ?array
    {
        $days = $this->salesByDay($window, $channel)->keyBy(fn (object $day): string => substr((string) $day->sale_day, 0, 10));

        if ($days->isEmpty()) {
            return null;
        }

        $window['start'] = CarbonImmutable::parse($days->keys()->min(), 'Asia/Manila')->startOfDay();
        $totals = [];

        for ($date = $window['start']; $date->lessThan($window['end']); $date = $date->addDay()) {
            $day = $days->get($date->toDateString());
            $totals[$date->dayOfWeekIso] ??= ['days' => 0, 'count' => 0, 'total' => 0.0];
            $totals[$date->dayOfWeekIso]['days']++;
            $totals[$date->dayOfWeekIso]['count'] += (int) ($day->sale_count ?? 0);
            $totals[$date->dayOfWeekIso]['total'] += (float) ($day->sale_total ?? 0);
        }

        $average = function (bool $weekend) use ($totals): float {
            $group = array_filter($totals, fn (int $weekday): bool => ($weekday >= 6) === $weekend, ARRAY_FILTER_USE_KEY);
            $days = array_sum(array_column($group, 'days'));

            return $days === 0 ? 0.0 : round(array_sum(array_column($group, 'total')) / $days, 2);
        };

        return [
            'window' => $window,
            'count' => (int) $days->sum('sale_count'),
            'weekdays' => collect($totals)
                ->map(fn (array $day, int $weekday): array => ['weekday' => $weekday, 'count' => $day['count'], 'average' => round($day['total'] / $day['days'], 2)])
                ->sortBy([['average', 'desc'], ['weekday', 'asc']])->values()->all(),
            'weekend' => $average(true),
            'weekday' => $average(false),
        ];
    }

    /**
     * The Philippine-time hours with the most recorded sales.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @return array{count: int, hours: list<array{hour: int, count: int}>}
     */
    public function busyHours(array $window, ?string $channel = null): array
    {
        $hour = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', datetime(transaction_date, '+8 hours')) AS INTEGER)" : 'HOUR(DATE_ADD(transaction_date, INTERVAL 8 HOUR))';
        $hours = $this->salesWithin($window, $channel)
            ->selectRaw("{$hour} as sale_hour, COUNT(*) as sale_count")
            ->groupBy('sale_hour')
            ->orderByDesc('sale_count')
            ->orderBy('sale_hour')
            ->get();

        return [
            'count' => (int) $hours->sum('sale_count'),
            'hours' => $hours->take(3)->map(fn (object $row): array => ['hour' => (int) $row->sale_hour, 'count' => (int) $row->sale_count])->values()->all(),
        ];
    }

    /**
     * Active products added in the window, newest first.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}|null  $window
     * @return array{count: int, products: Collection<int, Product>}
     */
    public function newProducts(?array $window): array
    {
        $added = Product::query()->where('status', 'active')
            ->when($window !== null, fn (Builder $query): Builder => $query
                ->where('created_at', '>=', $window['start']->utc()->format('Y-m-d H:i:s'))
                ->where('created_at', '<', $window['end']->utc()->format('Y-m-d H:i:s')));

        return ['count' => $added->count(), 'products' => $added->orderByDesc('created_at')->orderByDesc('id')->limit($window === null ? 5 : 8)->get()];
    }

    /**
     * In-stock products within a price limit, cheapest first.
     *
     * @param  array{min: ?int, max: ?int}  $price
     * @param  Collection<int, Product>|null  $only
     * @return Collection<int, Product>
     */
    public function withinPrice(array $price, ?Collection $only = null): Collection
    {
        return Product::query()->where('status', 'active')->where('quantity', '>', 0)
            ->when($price['min'] !== null, fn (Builder $query): Builder => $query->where('price', '>=', $price['min']))
            ->when($price['max'] !== null, fn (Builder $query): Builder => $query->where('price', '<=', $price['max']))
            ->when($only !== null, fn (Builder $query): Builder => $query->whereIn('id', $only->pluck('id')))
            ->orderBy('price')->orderBy('product_name')->get();
    }

    /**
     * Products ranked by units on paid sales, matching the existing best-seller rule.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}|null  $window
     * @return list<array{name: string, units: int}>
     */
    public function bestSellers(?array $window, int $limit = 5): array
    {
        return $this->soldItems($window)
            ->where('transactions.payment_status', 'paid')
            ->join('tbl_products as products', 'products.id', '=', 'items.product_id')
            ->groupBy('products.id', 'products.product_name')
            ->selectRaw('products.product_name as product_name, SUM(items.quantity) as units')
            ->orderByDesc('units')
            ->orderBy('products.product_name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => ['name' => $row->product_name, 'units' => (int) $row->units])
            ->all();
    }

    /**
     * Products or categories ranked by recorded sales amount, counting every sale that is not cancelled.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}|null  $window
     * @return list<array{name: string, units: int, amount: float}>
     */
    public function topEarners(?array $window, bool $byCategory = false, int $limit = 5): array
    {
        $query = $this->soldItems($window)->join('tbl_products as products', 'products.id', '=', 'items.product_id');

        $byCategory
            ? $query->join('tbl_categories as categories', 'categories.id', '=', 'products.category_id')->groupBy('categories.id', 'categories.category_name')->selectRaw('categories.category_name as entry_name')
            : $query->groupBy('products.id', 'products.product_name')->selectRaw('products.product_name as entry_name');

        return $query->selectRaw('SUM(items.quantity) as units, SUM(items.subtotal) as amount')
            ->orderByDesc('amount')
            ->orderBy('entry_name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => ['name' => $row->entry_name, 'units' => (int) $row->units, 'amount' => (float) $row->amount])
            ->all();
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @return array{units: int, sales: int}
     */
    public function unitsSold(array $window): array
    {
        $row = $this->soldItems($window)
            ->selectRaw('COALESCE(SUM(items.quantity), 0) as units, COUNT(DISTINCT items.transaction_id) as sales')
            ->first();

        return ['units' => (int) $row->units, 'sales' => (int) $row->sales];
    }

    /** @return Collection<int, Product> The three highest- or lowest-priced products that are in stock. */
    public function byPrice(bool $highestFirst): Collection
    {
        return Product::query()->where('status', 'active')->where('quantity', '>', 0)
            ->orderBy('price', $highestFirst ? 'desc' : 'asc')->orderBy('product_name')->limit(3)->get();
    }

    /**
     * In-stock products with no recorded sale in the last 30 days, longest on the rack first.
     *
     * @return array{products: list<array{name: string, quantity: int, price: float}>, count: int, in_stock: int, days: int}
     */
    public function slowMovers(CarbonImmutable $now, int $limit = 5): array
    {
        $sold = array_keys($this->unitsSoldRecently($now));
        $inStock = Product::query()->where('status', 'active')->where('quantity', '>', 0);
        $newSince = $now->setTimezone('Asia/Manila')->subDays(self::NEW_PRODUCT_DAYS)->toDateString();
        $slow = (clone $inStock)
            ->whereNotIn('id', $sold)
            ->where(fn (Builder $query): Builder => $query->whereNull('collection_date')->orWhere('collection_date', '<=', $newSince));

        return [
            'products' => (clone $slow)->orderBy('collection_date')->orderBy('product_name')->limit($limit)->get()
                ->map(fn (Product $product): array => ['name' => $product->product_name, 'quantity' => $product->quantity, 'price' => (float) $product->price])
                ->all(),
            'count' => $slow->count(),
            'in_stock' => $inStock->count(),
            'days' => self::SELLING_WINDOW_DAYS,
        ];
    }

    /**
     * Low-stock products, most urgent first: the ones that are selling, by how soon they run out.
     *
     * @param  Collection<int, Product>|null  $only  Limit the list to these products.
     * @return list<array{name: string, quantity: int, sold: int}>
     */
    public function lowStock(CarbonImmutable $now, ?Collection $only = null): array
    {
        $sold = $this->unitsSoldRecently($now);

        return Product::query()
            ->where('status', 'active')
            ->whereColumn('quantity', '<=', 'low_stock_threshold')
            ->when($only !== null, fn (Builder $query): Builder => $query->whereIn('id', $only->pluck('id')))
            ->get()
            ->map(fn (Product $product): array => [
                'name' => $product->product_name, 'quantity' => $product->quantity, 'sold' => $sold[$product->id] ?? 0,
            ])
            ->sortBy(fn (array $product): array => [
                $product['sold'] > 0 ? 0 : 1,
                $product['sold'] > 0 ? $product['quantity'] / $product['sold'] : $product['quantity'],
                -$product['sold'],
                $product['name'],
            ])
            ->values()
            ->all();
    }

    /** @return array{products: int, units: int, value: float} */
    public function inventory(): array
    {
        $row = Product::query()->where('status', 'active')
            ->selectRaw('COUNT(*) as products, COALESCE(SUM(quantity), 0) as units, COALESCE(SUM(quantity * price), 0) as stock_value')
            ->first();

        return ['products' => (int) $row->products, 'units' => (int) $row->units, 'value' => (float) $row->stock_value];
    }

    /** @return array{count: int, balance: float} */
    public function unpaid(): array
    {
        $row = UnpaidPayment::query()->where('status', 'pending')
            ->selectRaw('COUNT(*) as pending, COALESCE(SUM(balance), 0) as outstanding')
            ->first();

        return ['count' => (int) $row->pending, 'balance' => (float) $row->outstanding];
    }

    /**
     * Products in the sales that still have a balance, without the customers who bought them.
     *
     * @return list<array{name: string, quantity: int}>
     */
    public function unpaidItems(): array
    {
        return SalesTransactionItem::query()
            ->join('tbl_products', 'tbl_products.id', '=', 'tbl_sales_transaction_items.product_id')
            ->whereIn('tbl_sales_transaction_items.transaction_id', UnpaidPayment::query()->where('status', 'pending')->select('transaction_id'))
            ->groupBy('tbl_products.id', 'tbl_products.product_name')
            ->orderByRaw('SUM(tbl_sales_transaction_items.quantity) DESC')
            ->orderBy('tbl_products.product_name')
            ->selectRaw('tbl_products.product_name as name, SUM(tbl_sales_transaction_items.quantity) as units')
            ->toBase()->get()
            ->map(fn (object $row): array => ['name' => (string) $row->name, 'quantity' => (int) $row->units])
            ->all();
    }

    /**
     * Active products whose name, code or category contains every given word.
     *
     * @param  list<string>  $words
     * @param  bool  $everSold  Every match without a limit, including archived products, for totals of past sales.
     * @return Collection<int, Product>
     */
    public function findProducts(array $words, bool $everSold = false): Collection
    {
        if ($words === [] || count($words) > 5) {
            return collect();
        }

        $query = $everSold ? Product::withTrashed()->with('category') : Product::query()->with('category')->where('status', 'active');

        foreach ($words as $word) {
            // Only the start of a word counts: "eat" must not find "pleated".
            $start = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $this->singular($word)).'%';
            $startsWord = fn (string $column): string => "(LOWER({$column}) LIKE ? ESCAPE '!' OR LOWER({$column}) LIKE ? ESCAPE '!' OR LOWER({$column}) LIKE ? ESCAPE '!')";
            $patterns = [$start, '% '.$start, '%-'.$start];

            if (mb_strlen($word) < 3) {
                return collect();
            }

            $query->where(fn (Builder $match): Builder => $match
                ->whereRaw($startsWord('product_name'), $patterns)
                ->orWhereHas('category', fn (Builder $category): Builder => $category->whereRaw($startsWord('category_name'), $patterns)));
        }

        return $query->orderBy('product_name')->when(! $everSold, fn (Builder $found): Builder => $found->limit(30))->get();
    }

    /**
     * Units and amount sold for the given products, counting every sale that is not cancelled.
     *
     * @param  Collection<int, Product>  $products
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @return array{units: int, amount: float}
     */
    public function productSales(Collection $products, array $window): array
    {
        $row = $this->soldItems($window)
            ->whereIn('items.product_id', $products->pluck('id'))
            ->selectRaw('COALESCE(SUM(items.quantity), 0) as units, COALESCE(SUM(items.subtotal), 0) as amount')
            ->first();

        return ['units' => (int) $row->units, 'amount' => (float) $row->amount];
    }

    /** @return array<int, int> product id => units sold in the last 30 days */
    public function unitsSoldRecently(CarbonImmutable $now): array
    {
        return $this->soldItems($this->window('last_30_days', $now))
            ->groupBy('items.product_id')
            ->selectRaw('items.product_id as product_id, SUM(items.quantity) as units')
            ->pluck('units', 'product_id')
            ->map(fn (mixed $units): int => (int) $units)
            ->all();
    }

    /**
     * Sales of one channel or some products. With products, the amounts are those of the matching items only.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @param  Collection<int, Product>|null  $only
     * @return array{count: int, total: float, average: float, units: int}
     */
    public function salesOf(array $window, ?string $channel = null, ?Collection $only = null): array
    {
        $items = $this->soldItems($window, $channel, $only)
            ->selectRaw('COUNT(DISTINCT items.transaction_id) as sale_count, COALESCE(SUM(items.subtotal), 0) as sale_total, COALESCE(SUM(items.quantity), 0) as units')
            ->first();

        if ($only === null) {
            return [...$this->sales($window, $channel), 'units' => (int) $items->units];
        }

        $count = (int) $items->sale_count;

        return ['count' => $count, 'total' => (float) $items->sale_total, 'average' => $count > 0 ? round((float) $items->sale_total / $count, 2) : 0.0, 'units' => (int) $items->units];
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @param  Collection<int, Product>|null  $only
     * @return array<string, array{count: int, total: float}> Philippine date => sales, only the days with a sale.
     */
    public function salesPerDay(array $window, ?string $channel = null, ?Collection $only = null): array
    {
        $days = $only === null ? $this->salesByDay($window, $channel) : $this->soldItems($window, $channel, $only)
            ->selectRaw($this->dayExpression('transactions.transaction_date').' as sale_day, COUNT(DISTINCT items.transaction_id) as sale_count, SUM(items.subtotal) as sale_total')
            ->groupBy('sale_day')->get();

        return $days->mapWithKeys(fn (object $day): array => [substr((string) $day->sale_day, 0, 10) => ['count' => (int) $day->sale_count, 'total' => (float) $day->sale_total]])
            ->sortKeys()->all();
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @param  Collection<int, Product>|null  $only
     * @return array<string, array{count: int, total: float}> "walk_in", a platform, or "" for an online sale without one.
     */
    public function salesPerChannel(array $window, ?string $channel = null, ?Collection $only = null): array
    {
        $query = $only === null
            ? $this->salesWithin($window, $channel)->toBase()->selectRaw('sale_type, online_platform, COUNT(*) as sale_count, SUM(total_amount) as sale_total')
            : $this->soldItems($window, $channel, $only)->selectRaw('transactions.sale_type, transactions.online_platform, COUNT(DISTINCT items.transaction_id) as sale_count, SUM(items.subtotal) as sale_total');
        $channels = [];

        foreach ($query->groupBy('sale_type', 'online_platform')->get() as $row) {
            $name = $row->sale_type === 'walk_in' ? 'walk_in' : (string) $row->online_platform;
            $channels[$name] = ['count' => ($channels[$name]['count'] ?? 0) + (int) $row->sale_count, 'total' => ($channels[$name]['total'] ?? 0.0) + (float) $row->sale_total];
        }

        return $channels;
    }

    /**
     * Every product or category sold, by amount, counting every sale that is not cancelled.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @param  Collection<int, Product>|null  $only
     * @return array<int, array{name: string, category: string, units: int, amount: float}> Keyed by product or category id.
     */
    public function soldPer(string $entry, array $window, ?string $channel = null, ?Collection $only = null): array
    {
        $query = $this->soldItems($window, $channel, $only)
            ->join('tbl_products as products', 'products.id', '=', 'items.product_id')
            ->join('tbl_categories as categories', 'categories.id', '=', 'products.category_id');

        $entry === 'category'
            ? $query->groupBy('categories.id', 'categories.category_name')->selectRaw('categories.id as entry_id, categories.category_name as entry_name, categories.category_name as category_name')
            : $query->groupBy('products.id', 'products.product_name', 'categories.category_name')->selectRaw('products.id as entry_id, products.product_name as entry_name, categories.category_name as category_name');

        return $query->selectRaw('SUM(items.quantity) as units, SUM(items.subtotal) as amount')
            ->orderByDesc('units')->orderByDesc('amount')->orderBy('entry_name')->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->entry_id => ['name' => (string) $row->entry_name, 'category' => (string) $row->category_name, 'units' => (int) $row->units, 'amount' => (float) $row->amount]])
            ->all();
    }

    /** The first collection date that is still too new to be called slow. */
    public function newProductsSince(CarbonImmutable $now): string
    {
        return $now->setTimezone('Asia/Manila')->subDays(self::NEW_PRODUCT_DAYS)->toDateString();
    }

    private function dayExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "DATE(datetime({$column}, '+8 hours'))" : "DATE(DATE_ADD({$column}, INTERVAL 8 HOUR))";
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}|null  $window
     * @param  Collection<int, Product>|null  $only
     */
    private function soldItems(?array $window, ?string $channel = null, ?Collection $only = null): \Illuminate\Database\Query\Builder
    {
        return DB::table('tbl_sales_transaction_items as items')
            ->join('tbl_sales_transactions as transactions', 'transactions.id', '=', 'items.transaction_id')
            ->whereNotIn('transactions.payment_status', SalesTransaction::NOT_COUNTED)
            ->when(in_array($channel, ['online', 'walk_in'], true), fn ($query) => $query->where('transactions.sale_type', $channel))
            ->when(in_array($channel, ['TikTok', 'Facebook', 'Messenger'], true), fn ($query) => $query->where('transactions.sale_type', 'online')->where('transactions.online_platform', $channel))
            ->when($only !== null, fn ($query) => $query->whereIn('items.product_id', $only->pluck('id')))
            ->when($window !== null, fn ($query) => $query
                ->where('transactions.transaction_date', '>=', $window['start']->utc()->format('Y-m-d H:i:s'))
                ->where('transactions.transaction_date', '<', $window['end']->utc()->format('Y-m-d H:i:s')));
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @param  string|null  $channel  "online", "walk_in", or one online platform.
     * @return Builder<SalesTransaction>
     */
    private function salesWithin(array $window, ?string $channel = null): Builder
    {
        return SalesTransaction::query()
            ->when(in_array($channel, ['online', 'walk_in'], true), fn (Builder $query): Builder => $query->where('sale_type', $channel))
            ->when(in_array($channel, ['TikTok', 'Facebook', 'Messenger'], true), fn (Builder $query): Builder => $query->where('sale_type', 'online')->where('online_platform', $channel))
            ->where('transaction_date', '>=', $window['start']->utc()->format('Y-m-d H:i:s'))
            ->where('transaction_date', '<', $window['end']->utc()->format('Y-m-d H:i:s'));
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $window
     * @return Collection<int, SalesTransaction>
     */
    private function salesByDay(array $window, ?string $channel = null): Collection
    {
        $day = $this->dayExpression('transaction_date');

        return $this->salesWithin($window, $channel)
            ->selectRaw("{$day} as sale_day, COUNT(*) as sale_count, SUM(total_amount) as sale_total")
            ->groupBy('sale_day')
            ->get();
    }

    private function singular(string $word): string
    {
        return match (true) {
            str_ends_with($word, 'ves') && mb_strlen($word) > 4 => mb_substr($word, 0, -3),
            preg_match('/(?:ss|sh|ch|x)es$/u', $word) === 1 => mb_substr($word, 0, -2),
            str_ends_with($word, 's') && ! str_ends_with($word, 'ss') && mb_strlen($word) > 3 => mb_substr($word, 0, -1),
            default => $word,
        };
    }
}
