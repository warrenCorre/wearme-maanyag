<?php

namespace App\Services\Assistant;

use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The read-only lookups Maanyag may use while chatting with the Store Owner.
 *
 * The Owner approved sharing product names, categories, prices, stock and units sold with Gemini.
 * No lookup returns a customer, a contact, an address, a transaction number or a single sale.
 */
class AssistantStoreChatTools
{
    private const PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year', 'last_7_days', 'last_30_days', 'last_90_days'];

    private const CHANNELS = ['online', 'walk_in', 'TikTok', 'Facebook', 'Messenger'];

    private const PRODUCT_LIMIT = 30;

    /** Which records each lookup reads, for the source line under the reply. */
    private const SOURCES = [
        'get_sales' => 'sales', 'rank_products' => 'sales', 'get_product_sales' => 'sales', 'get_sales_patterns' => 'sales',
        'find_products' => 'products', 'get_slow_products' => 'products', 'get_unpaid' => 'unpaid', 'get_store_overview' => 'overview',
    ];

    public function __construct(private AssistantStoreFactsService $facts) {}

    /** @return list<array<string, mixed>> */
    public function declarations(): array
    {
        $period = [
            'type' => 'string',
            'description' => 'One of '.implode(', ', self::PERIODS).', or month:YYYY-MM for a named month, or day:YYYY-MM-DD for one day. Weeks start on Monday.',
        ];
        $words = ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4, 'description' => 'Words from the product name or category, such as ["denim", "jacket"]. Every word must match.'];
        $tool = fn (string $name, string $description, array $properties, array $required = []): array => [
            'type' => 'function', 'name' => $name, 'description' => $description,
            'parameters' => ['type' => 'object', 'properties' => $properties === [] ? (object) [] : $properties, 'required' => $required],
        ];

        return [
            $tool('get_store_overview', 'The whole store right now: sales today and this month, stock, low stock and unpaid balances. Use it for "how is the store doing" or when advice needs the general picture.', []),
            $tool('get_sales', 'Number of sales, total, average sale and average per day for one period, already compared with the fair period before it. Can be limited to one channel.', [
                'period' => $period, 'channel' => ['type' => 'string', 'enum' => self::CHANNELS],
            ], ['period']),
            $tool('get_sales_patterns', 'Best and weakest day of a period, the average per day of the week, and the busiest hours.', ['period' => $period], ['period']),
            $tool('rank_products', 'Products or categories that sold the most, by pieces or by amount. Leave period out for all time.', [
                'by' => ['type' => 'string', 'enum' => ['pieces', 'amount', 'category']], 'period' => $period,
            ], ['by']),
            $tool('get_product_sales', 'Pieces and amount sold of the matching products in one period, per product.', ['words' => $words, 'period' => $period], ['words', 'period']),
            $tool('find_products', 'Products with their category, price, stock, collection date and pieces sold in the last 30 days. Use status to list low, out-of-stock or newest products.', [
                'words' => $words,
                'status' => ['type' => 'string', 'enum' => ['any', 'in_stock', 'low_stock', 'out_of_stock', 'newest']],
                'min_price' => ['type' => 'number'], 'max_price' => ['type' => 'number'],
            ]),
            $tool('get_slow_products', 'In-stock products that were not sold in the last 30 days.', []),
            $tool('get_unpaid', 'Total unpaid balance, the number of unpaid sales, and which products are in those sales. Customers are never included.', []),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed> Facts for the reply, or an "error" the model can act on.
     */
    public function execute(string $name, array $arguments, CarbonImmutable $now): array
    {
        try {
            return match ($name) {
                'get_store_overview' => $this->overview($now),
                'get_sales' => $this->sales($this->period($arguments['period'] ?? null, $now), $this->channel($arguments['channel'] ?? null), $now),
                'get_sales_patterns' => $this->patterns($this->period($arguments['period'] ?? null, $now), $now),
                'rank_products' => $this->ranking($arguments['by'] ?? null, isset($arguments['period']) ? $this->period($arguments['period'], $now) : null, $now),
                'get_product_sales' => $this->productSales($this->words($arguments['words'] ?? null, required: true), $this->period($arguments['period'] ?? null, $now), $now),
                'find_products' => $this->products($arguments, $now),
                'get_slow_products' => $this->slow($now),
                'get_unpaid' => $this->unpaid(),
                default => ['error' => 'There is no such lookup.'],
            };
        } catch (InvalidArgumentException $exception) {
            return ['error' => $exception->getMessage()];
        }
    }

    /**
     * @param  list<string>  $names
     * @return string|null The writer's source key for these lookups.
     */
    public function sourceFor(array $names): ?string
    {
        $sources = array_values(array_unique(array_filter(array_map(fn (string $name): ?string => self::SOURCES[$name] ?? null, $names))));

        return match (count($sources)) {
            0 => null,
            1 => $sources[0],
            default => 'overview',
        };
    }

    /** @return array<string, mixed> */
    private function overview(CarbonImmutable $now): array
    {
        $inventory = $this->facts->inventory();
        $low = $this->facts->lowStock($now);

        return [
            'sales_today' => $this->sales('today', null, $now),
            'sales_this_month' => $this->sales('this_month', null, $now),
            'stock' => ['products' => $inventory['products'], 'pieces' => $inventory['units'], 'value_at_selling_price' => $inventory['value']],
            'low_stock' => ['count' => count($low), 'products' => array_slice($low, 0, 10)],
            'unpaid' => $this->unpaid(),
        ];
    }

    /** @return array<string, mixed> */
    private function sales(string $period, ?string $channel, CarbonImmutable $now): array
    {
        $window = $this->facts->window($period, $now);
        $earlierWindow = $this->facts->previousWindow($period, $now);
        $sales = $this->facts->sales($window, $channel);
        $earlier = $this->facts->sales($earlierWindow, $channel);
        $change = round($sales['total'] - $earlier['total'], 2);
        $days = max(1, (int) $window['start']->diffInDays($window['end']));

        return [
            'period' => $this->dates($window),
            ...($channel === null ? [] : ['channel' => $channel]),
            'sales_count' => $sales['count'], 'total' => $sales['total'], 'average_sale' => $sales['average'],
            'days' => $days, 'average_per_day' => round($sales['total'] / $days, 2),
            'compared_with' => [
                'period' => $this->dates($earlierWindow), 'sales_count' => $earlier['count'], 'total' => $earlier['total'],
                'difference' => abs($change), 'direction' => $change > 0 ? 'higher' : ($change < 0 ? 'lower' : 'same'),
                'percent' => $earlier['total'] > 0.0 ? abs((int) round($change / $earlier['total'] * 100)) : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function patterns(string $period, CarbonImmutable $now): array
    {
        $window = $this->facts->window($period, $now);
        $day = fn (?array $found): ?array => $found === null ? null : [
            'date' => $found['date']->format('l, M j, Y'), 'sales_count' => $found['count'], 'total' => $found['total'],
        ];
        $weekdays = $this->facts->byWeekday($window);
        $hours = $this->facts->busyHours($window);

        return [
            'period' => $this->dates($window),
            'best_day' => $day($this->facts->bestDay($window)),
            'weakest_day_with_a_sale' => $day($this->facts->bestDay($window, lowest: true)),
            'average_per_weekday' => array_map(fn (array $entry): array => [
                'day' => CarbonImmutable::parse('2026-01-04')->addDays($entry['weekday'])->format('l'), 'sales_count' => $entry['count'], 'average' => $entry['average'],
            ], $weekdays['weekdays'] ?? []),
            'busiest_hours' => array_map(fn (array $entry): array => [
                'hour' => CarbonImmutable::createFromTime($entry['hour'])->format('g A'), 'sales_count' => $entry['count'],
            ], $hours['hours']),
            'note' => $hours['count'] < 20 ? 'Only a few sales, so treat any pattern as a rough guess.' : null,
        ];
    }

    /** @return array<string, mixed> */
    private function ranking(mixed $by, ?string $period, CarbonImmutable $now): array
    {
        $window = $period === null ? null : $this->facts->window($period, $now);
        $rows = match ($by) {
            'pieces' => array_map(fn (array $row): array => ['name' => $row['name'], 'pieces' => $row['units']], $this->facts->bestSellers($window, 8)),
            'amount', 'category' => array_map(fn (array $row): array => ['name' => $row['name'], 'pieces' => $row['units'], 'amount' => $row['amount']], $this->facts->topEarners($window, $by === 'category', 8)),
            default => throw new InvalidArgumentException('Choose by: pieces, amount or category.'),
        };

        return [
            'period' => $window === null ? 'all time' : $this->dates($window), 'ranked_by' => $by, 'top' => $rows,
            'counts' => $by === 'pieces' ? 'fully paid sales only' : 'all recorded sales, including unpaid ones',
        ];
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>
     */
    private function productSales(array $words, string $period, CarbonImmutable $now): array
    {
        $products = $this->facts->findProducts($words);

        if ($products->isEmpty()) {
            return ['matches' => 0, 'note' => 'No active product matches those words.'];
        }

        $window = $this->facts->window($period, $now);
        $total = $this->facts->productSales($products, $window);

        return [
            'period' => $this->dates($window), 'matches' => $products->count(), 'pieces_sold' => $total['units'], 'amount' => $total['amount'],
            'per_product' => $products->take(10)->map(function (Product $product) use ($window): array {
                $sold = $this->facts->productSales(collect([$product]), $window);

                return ['name' => $product->product_name, 'pieces_sold' => $sold['units'], 'amount' => $sold['amount']];
            })->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function products(array $arguments, CarbonImmutable $now): array
    {
        $words = $this->words($arguments['words'] ?? null);
        $status = $arguments['status'] ?? 'any';
        $products = $words === []
            ? Product::query()->with('category')->where('status', 'active')->orderBy('product_name')->get()
            : $this->facts->findProducts($words);
        $products = $products
            ->when(is_numeric($arguments['min_price'] ?? null), fn (Collection $found): Collection => $found->filter(fn (Product $product): bool => (float) $product->price >= (float) $arguments['min_price']))
            ->when(is_numeric($arguments['max_price'] ?? null), fn (Collection $found): Collection => $found->filter(fn (Product $product): bool => (float) $product->price <= (float) $arguments['max_price']));
        $products = match ($status) {
            'in_stock' => $products->filter(fn (Product $product): bool => $product->quantity > 0),
            'low_stock' => $products->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold),
            'out_of_stock' => $products->filter(fn (Product $product): bool => $product->quantity <= 0),
            'newest' => $products->sortByDesc('created_at'),
            default => $products,
        };
        $sold = $this->facts->unitsSoldRecently($now);

        return [
            'matches' => $products->count(),
            'total_pieces' => (int) $products->sum('quantity'),
            'products' => $products->take(self::PRODUCT_LIMIT)->map(fn (Product $product): array => [
                'name' => $product->product_name, 'category' => $product->category?->category_name, 'price' => (float) $product->price,
                'stock' => $product->quantity, 'low_stock_alert_at' => $product->low_stock_threshold,
                'collected' => $product->collection_date?->format('M j, Y'), 'sold_last_30_days' => $sold[$product->id] ?? 0,
            ])->values()->all(),
            ...($products->count() > self::PRODUCT_LIMIT ? ['note' => 'Only the first '.self::PRODUCT_LIMIT.' are listed.'] : []),
        ];
    }

    /** @return array<string, mixed> */
    private function slow(CarbonImmutable $now): array
    {
        $slow = $this->facts->slowMovers($now, 10);

        return ['count' => $slow['count'], 'products_in_stock' => $slow['in_stock'], 'not_sold_for_days' => $slow['days'], 'products' => $slow['products'], 'note' => 'Products collected in the last 14 days are left out because they are still new.'];
    }

    /** @return array<string, mixed> */
    private function unpaid(): array
    {
        $unpaid = $this->facts->unpaid();

        return ['unpaid_sales' => $unpaid['count'], 'total_balance' => $unpaid['balance'], 'items_in_those_sales' => $this->facts->unpaidItems(), 'note' => 'These sales may belong to different buyers. Who has which item and balance is only on the Unpaid sales page, so do not address these items or this total to one buyer.'];
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, running: bool}
     *
     * @throws InvalidArgumentException When the period is unknown or in the future.
     */
    public function windowFor(mixed $period, CarbonImmutable $now): array
    {
        return $this->facts->window($this->period($period, $now), $now);
    }

    private function period(mixed $period, CarbonImmutable $now): string
    {
        $today = $now->setTimezone('Asia/Manila')->startOfDay();

        if (is_string($period) && in_array($period, self::PERIODS, true)) {
            return $period;
        }

        if (is_string($period) && preg_match('/^(day|month):(\d{4})-(\d{2})(?:-(\d{2}))?$/', $period, $match) === 1
            && ($match[1] === 'day') === isset($match[4]) && checkdate((int) $match[3], (int) ($match[4] ?? 1), (int) $match[2])) {
            $date = CarbonImmutable::create((int) $match[2], (int) $match[3], (int) ($match[4] ?? 1), 0, 0, 0, 'Asia/Manila');

            if ($date->greaterThan($today)) {
                throw new InvalidArgumentException('That date is in the future, so there are no records for it yet.');
            }

            return $match[1] === 'day' ? 'day:'.$date->toDateString() : 'month:'.$date->month.':'.$date->year;
        }

        throw new InvalidArgumentException('Use one of '.implode(', ', self::PERIODS).', month:YYYY-MM or day:YYYY-MM-DD.');
    }

    private function channel(mixed $channel): ?string
    {
        return is_string($channel) && in_array($channel, self::CHANNELS, true) ? $channel : null;
    }

    /** @return list<string> */
    private function words(mixed $words, bool $required = false): array
    {
        $words = is_array($words) ? $words : [];
        $clean = collect($words)->filter(fn (mixed $word): bool => is_string($word))
            ->flatMap(fn (string $word): array => preg_split('/[^\pL\pN]+/u', mb_strtolower($word), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3)->unique()->take(5)->values()->all();

        if ($clean === [] && ($required || $words !== [])) {
            throw new InvalidArgumentException('Give at least one product or category word of three letters or more.');
        }

        return $clean;
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable, running: bool} $window */
    private function dates(array $window): string
    {
        $last = $window['end']->subDay();
        $range = $window['start']->isSameDay($last) ? $last->format('D, M j, Y') : $window['start']->format('M j, Y').' to '.$last->format('M j, Y');

        return $range.($window['running'] ? ' (not finished yet)' : '');
    }
}
