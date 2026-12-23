<?php

namespace App\Services\Assistant;

use App\Models\Product;
use App\Models\UnpaidPayment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Builds the report the Owner described to Maanyag: chosen sections, any dates, one category or
 * channel, and a comparison.
 *
 * Gemini only chooses the options. Every figure is calculated here, and the title and the notes of
 * the file come from what is really inside it. No section holds a customer.
 *
 * @phpstan-type Window array{start: CarbonImmutable, end: CarbonImmutable, running: bool}
 * @phpstan-type Spec array{sections: list<string>, window: Window|null, compare: Window|null, words: list<string>, channel: string|null}
 */
class AssistantReportBuilder
{
    /** Each section, its title, and which of the period, product words and channel it follows. */
    public const SECTIONS = [
        'sales_totals' => ['Sales summary', 'period', 'words', 'channel'],
        'sales_by_day' => ['Sales by day', 'period', 'words', 'channel'],
        'sales_by_channel' => ['Sales by channel', 'period', 'words', 'channel'],
        'sales_by_category' => ['Sales by category', 'period', 'words', 'channel'],
        'products_sold' => ['Best sellers', 'period', 'words', 'channel'],
        'busy_days' => ['Busy days', 'period', 'channel'],
        'products_not_sold' => ['Products not sold', 'period', 'words'],
        'low_stock' => ['Low stock', 'words'],
        'stock_list' => ['Stock list', 'words'],
        'unpaid' => ['Unpaid sales'],
    ];

    public const CHANNELS = ['walk_in' => 'Walk-in', 'online' => 'Online', 'Facebook' => 'Facebook', 'TikTok' => 'TikTok', 'Messenger' => 'Messenger'];

    private const RANGE = '/^(\d{4}-\d{2}-\d{2})\s*(?:to|:)\s*(\d{4}-\d{2}-\d{2})$/';

    private const LONGEST_DAILY_LIST = 62;

    public function __construct(private AssistantStoreFactsService $facts, private AssistantStoreChatTools $tools) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return Spec
     *
     * @throws InvalidArgumentException With a reason that Maanyag can act on.
     */
    public function specFrom(array $arguments, CarbonImmutable $now): array
    {
        $sections = is_array($arguments['sections'] ?? null) ? array_values(array_unique(array_filter($arguments['sections'], is_string(...)))) : [];

        if ($sections === [] || array_diff($sections, array_keys(self::SECTIONS)) !== []) {
            throw new InvalidArgumentException('Choose sections from: '.implode(', ', array_keys(self::SECTIONS)).'.');
        }

        $channel = $arguments['channel'] ?? null;

        if ($channel !== null && ! isset(self::CHANNELS[$channel])) {
            throw new InvalidArgumentException('Choose a channel from: '.implode(', ', array_keys(self::CHANNELS)).'.');
        }

        $words = $this->words($arguments['words'] ?? []);

        if ($words !== [] && $this->facts->findProducts($words, everSold: true)->isEmpty()) {
            throw new InvalidArgumentException('No product or category matches "'.implode(' ', $words).'". Tell the Owner, or try another word.');
        }

        $period = $arguments['period'] ?? null;
        $window = $compare = null;

        if ($this->followsPeriod($sections)) {
            $period = $this->period($period ?? $this->usualPeriod($sections), $now);
            $window = $this->facts->window($period, $now);
            $compare = match ($arguments['compare_with'] ?? null) {
                null, '', 'none' => null,
                'previous' => $this->facts->previousWindow($period, $now),
                default => $this->facts->window($this->period($arguments['compare_with'], $now), $now),
            };

            // A period compared with itself says nothing.
            $compare = $compare == $window ? null : $compare;
        }

        return ['sections' => $sections, 'window' => $window, 'compare' => $compare, 'words' => $words, 'channel' => $channel];
    }

    /**
     * The options as they were asked, so "this month" is still this month when the report is made again later.
     *
     * @param  Spec  $spec
     * @param  array<string, mixed>  $arguments
     * @return array{report: 'custom', format: string, sections: list<string>, period: string|null, words: list<string>, channel: string|null, compare_with: string}
     */
    public function optionsFrom(array $spec, array $arguments): array
    {
        return [
            'report' => 'custom', 'format' => $arguments['format'] ?? 'pdf', 'sections' => $spec['sections'],
            'period' => $spec['window'] === null ? null : ($arguments['period'] ?? $this->usualPeriod($spec['sections'])),
            'words' => $spec['words'], 'channel' => $spec['channel'], 'compare_with' => $spec['compare'] === null ? 'none' : $arguments['compare_with'],
        ];
    }

    /** @param list<string> $sections */
    public function followsPeriod(array $sections): bool
    {
        return array_filter($sections, fn (string $section): bool => $this->follows($section, 'period')) !== [];
    }

    /** @param array<string, mixed> $options */
    public function savedTitle(array $options, CarbonImmutable $now): string
    {
        $spec = $this->specFrom($options, $now);

        return $this->heading($spec)
            .($spec['window'] === null ? '' : ', '.(self::movingPeriod($options['period'] ?? $this->usualPeriod($spec['sections'])) ?? $this->dates($spec['window'])))
            .match (true) {
                $spec['compare'] === null => '',
                $options['compare_with'] === 'previous' => ' vs the period before',
                default => ' vs '.(self::movingPeriod($options['compare_with']) ?? $this->dates($spec['compare'])),
            };
    }

    /** "this month" and "last 30 days" move with the calendar; "November 2026" does not. */
    public static function movingPeriod(string $period): ?string
    {
        return preg_match('/^(?:today|yesterday|(?:this|last)_\w+)$/', $period) === 1 ? str_replace('_', ' ', $period) : null;
    }

    /** @param list<string> $sections */
    private function usualPeriod(array $sections): string
    {
        return $sections === ['products_not_sold'] ? 'last_30_days' : 'this_month';
    }

    /**
     * The options as they stand in the signed link: real dates, so the file stays the same report later.
     *
     * @param  Spec  $spec
     * @return array<string, string>
     */
    public function toQuery(array $spec): array
    {
        $dates = fn (?array $window): ?string => $window === null ? null : $window['start']->toDateString().':'.$window['end']->subDay()->toDateString();

        return array_filter([
            'sections' => implode(',', $spec['sections']), 'period' => $dates($spec['window']), 'compare_with' => $dates($spec['compare']),
            'words' => implode(',', $spec['words']), 'channel' => $spec['channel'],
        ]);
    }

    /**
     * @param  array<string, string|null>  $query
     * @return Spec
     */
    public function specFromQuery(array $query, CarbonImmutable $now): array
    {
        return $this->specFrom([
            ...$query, 'sections' => explode(',', $query['sections'] ?? ''), 'words' => array_filter(explode(',', $query['words'] ?? '')),
        ], $now);
    }

    /**
     * "Best sellers (dress), Dec 1 to 22, 2026", from the options only.
     *
     * @param  Spec  $spec
     */
    public function title(array $spec, CarbonImmutable $now): string
    {
        return $this->heading($spec).', '
            .($spec['window'] === null ? $now->setTimezone('Asia/Manila')->format('M j, Y') : $this->dates($spec['window']))
            .($spec['compare'] === null ? '' : ' vs '.$this->dates($spec['compare']));
    }

    /** @param Spec $spec */
    private function heading(array $spec): string
    {
        $names = array_map(fn (string $section): string => $section === 'sales_by_day' && $this->isMonthly($spec['window']) ? 'Sales by month' : self::SECTIONS[$section][0], $spec['sections']);
        $title = count($names) <= 2 ? $names[0].(isset($names[1]) ? ' and '.lcfirst($names[1]) : '') : 'Store report';
        $filter = $this->filter($spec);

        return $title.($filter === '' ? '' : ' ('.$filter.')');
    }

    /**
     * @param  Spec  $spec
     * @return array{title: string, period: string|null, compared_with: string|null, filter: string|null, points: list<string>, sections: list<array<string, mixed>>}
     */
    public function build(array $spec, CarbonImmutable $now): array
    {
        $only = $spec['words'] === [] ? null : $this->facts->findProducts($spec['words'], everSold: true);

        $sections = array_map(function (string $name) use ($spec, $only, $now): array {
            $section = match ($name) {
                'sales_totals' => $this->salesTotals($spec, $only),
                'sales_by_day' => $this->salesByDay($spec, $only),
                'sales_by_channel' => $this->salesByChannel($spec, $only),
                'sales_by_category' => $this->sold('category', $spec, $only),
                'products_sold' => $this->sold('product', $spec, $only),
                'busy_days' => $this->busyDays($spec),
                'products_not_sold' => $this->notSold($spec, $only, $now),
                'low_stock' => $this->lowStock($only, $now),
                'stock_list' => $this->stockList($only, $now),
                'unpaid' => $this->unpaid(),
            };

            return ['name' => $name, 'title' => self::SECTIONS[$name][0], ...$section, 'scope' => $section['scope'].$this->unusedFilter($name, $spec)];
        }, $spec['sections']);

        return [
            'title' => $this->title($spec, $now),
            'period' => $spec['window'] === null ? null : $this->dates($spec['window']),
            'compared_with' => $spec['compare'] === null ? null : $this->dates($spec['compare']),
            'filter' => $this->filter($spec) ?: null,
            'points' => $this->points($spec, array_column($sections, null, 'name')),
            'sections' => $sections,
        ];
    }

    /**
     * What Maanyag may say about the file: its real contents, without single sales.
     *
     * @param  array{title: string, period: string|null, compared_with: string|null, filter: string|null, points: list<string>, sections: list<array<string, mixed>>}  $report
     * @return array<string, mixed>
     */
    public function describe(array $report): array
    {
        return array_filter([
            'title' => $report['title'], 'period' => $report['period'],
            'compared_with' => $report['compared_with'] ?? 'Nothing. This file has no comparison, so do not say it compares anything.',
            'limited_to' => $report['filter'] ?? 'Nothing. It covers all products and channels.',
            'main_points_in_the_file' => $report['points'],
            'contains' => array_map(fn (array $section): array => array_filter([
                'section' => $section['title'], 'covers' => $section['scope'], 'rows' => count($section['rows']),
                'empty' => $section['rows'] === [] ? $section['empty'] : null,
                'first_rows' => $section['name'] === 'unpaid' ? null : array_map(
                    fn (array $row): array => array_combine($section['columns'], array_column($row, 0)), array_slice($section['rows'], 0, 5),
                ),
                'total' => isset($section['total']) ? array_filter(array_combine($section['columns'], array_column($section['total'], 0)), is_numeric(...)) : null,
            ], fn (mixed $value): bool => $value !== null && $value !== []), $report['sections']),
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The figures one note may use. A note that names products, channels or days gets only their rows and the
     * totals, so a real figure cannot be given to the wrong product. Single unpaid sales are never included.
     *
     * @param  array<string, mixed>  $report
     */
    public function figuresFor(array $report, string $note): string
    {
        $always = [$report['period'], $report['compared_with'] ?? '', $report['filter'] ?? ''];
        $rows = [];

        foreach ($report['sections'] as $section) {
            // The headings hold figures too: "Sold in 30 days".
            $always[] = implode(' | ', [...$section['columns'], ...array_column($section['total'] ?? [], 0)]);

            foreach ($section['name'] === 'unpaid' ? [] : $section['rows'] as $row) {
                $line = implode(' | ', array_column($row, 0));

                if ($section['name'] === 'sales_totals') {
                    $always[] = $line;
                } else {
                    $rows[] = ['label' => $this->label($row), 'line' => $line];
                }
            }
        }

        $named = array_filter($rows, fn (array $row): bool => $this->isIn($row['label'], $note));
        $others = $named === [] ? [] : array_diff(array_column($rows, 'label'), array_column($named, 'label'));
        $points = array_filter($report['points'], fn (string $point): bool => array_filter($others, fn (string $label): bool => $this->isIn($label, $point)) === []);

        return implode("\n", [...$always, ...$points, ...array_column($named === [] ? $rows : $named, 'line')]);
    }

    /** @param array<string, mixed> $report */
    public function isNamedIn(array $report, string $note): bool
    {
        return collect($report['sections'])->whereNotIn('name', ['sales_totals', 'unpaid'])->pluck('rows')->collapse()
            ->contains(fn (array $row): bool => $this->isIn($this->label($row), $note));
    }

    /**
     * "Thu, Dec 3" is also named by "Dec 3".
     *
     * @param  list<array{mixed, string}>  $row
     */
    private function label(array $row): string
    {
        return preg_replace('/^\pL{3}, /u', '', (string) $row[0][0]) ?? '';
    }

    private function isIn(string $label, string $text): bool
    {
        return $label !== '' && preg_match('/(?<![\pL\d])'.preg_quote($label, '/').'(?![\pL\d])/iu', $text) === 1;
    }

    /**
     * The notes for the file's link: encrypted, because links end up in browser histories and server logs.
     *
     * @param  list<string>  $notes
     */
    public function sealNotes(array $notes, CarbonImmutable $now): string
    {
        return Crypt::encryptString(base64_encode(gzdeflate(json_encode(['items' => $notes, 'written' => $now->format('M j, Y, g:i A')], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 9)));
    }

    /** @return array{items: list<string>, written: string}|null */
    public function openNotes(?string $sealed): ?array
    {
        if ($sealed === null) {
            return null;
        }

        try {
            return json_decode((string) gzinflate((string) base64_decode(Crypt::decryptString($sealed), true)), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new InvalidArgumentException('The notes of this report can no longer be read.');
        }
    }

    /**
     * @param  Spec  $spec
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function salesTotals(array $spec, ?Collection $only): array
    {
        $now = $this->facts->salesOf($spec['window'], $spec['channel'], $only);
        $then = $spec['compare'] === null ? null : $this->facts->salesOf($spec['compare'], $spec['channel'], $only);
        $rows = [];

        foreach (['total' => ['Total sales', 'money'], 'count' => ['Number of sales', 'count'], 'average' => ['Average sale', 'money'], 'units' => ['Pieces sold', 'count']] as $key => [$label, $format]) {
            $rows[] = [[$label, 'text'], [$now[$key], $format], ...($then === null ? [] : [[$then[$key], $format], ...$this->change($now[$key], $then[$key], $format)])];
        }

        return [
            'scope' => 'All recorded sales, including unpaid ones.'.($only === null ? '' : ' Amounts are for the matching products only.'),
            'columns' => ['Figure', 'Result', ...($then === null ? [] : ['Compared period', 'Change', 'Change %'])], 'rows' => $rows, 'empty' => '',
        ];
    }

    /**
     * @param  Spec  $spec
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function salesByDay(array $spec, ?Collection $only): array
    {
        $days = $this->facts->salesPerDay($spec['window'], $spec['channel'], $only);
        $isMonthly = $this->isMonthly($spec['window']);
        $all = [];

        for ($date = $spec['window']['start']; $date->lessThan($spec['window']['end']); $date = $date->addDay()) {
            $label = $date->format($isMonthly ? 'M Y' : 'M j');
            $day = $days[$date->toDateString()] ?? ['count' => 0, 'total' => 0.0];
            $all[$label] ??= ['label' => $isMonthly ? $label : $date->format('D, M j'), 'count' => 0, 'total' => 0.0];
            $all[$label]['count'] += $day['count'];
            $all[$label]['total'] += $day['total'];
        }

        $sold = array_filter($all, fn (array $entry): bool => $entry['count'] > 0);

        return [
            'title' => $isMonthly ? 'Sales by month' : 'Sales by day',
            'scope' => ($isMonthly ? 'One row per month' : 'One row per day').' with a sale, including unpaid sales.',
            'columns' => [$isMonthly ? 'Month' : 'Day', 'Sales', 'Total'],
            'rows' => array_values(array_map(fn (array $entry): array => [[$entry['label'], 'text'], [$entry['count'], 'count'], [$entry['total'], 'money']], $sold)),
            'total' => [['Total', 'text'], [array_sum(array_column($sold, 'count')), 'count'], [array_sum(array_column($sold, 'total')), 'money']],
            'chart' => ['labels' => array_map(strval(...), array_keys($all)), 'values' => array_column($all, 'total')],
            'empty' => 'Nothing was sold in this period.',
        ];
    }

    /**
     * @param  Spec  $spec
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function salesByChannel(array $spec, ?Collection $only): array
    {
        $now = $this->facts->salesPerChannel($spec['window'], $spec['channel'], $only);
        $then = $spec['compare'] === null ? null : $this->facts->salesPerChannel($spec['compare'], $spec['channel'], $only);
        $shown = match ($spec['channel']) {
            null => ['walk_in', 'Facebook', 'TikTok'],
            'online' => ['Facebook', 'TikTok'],
            default => [$spec['channel']],
        };
        $total = array_sum(array_column($now, 'total'));
        $none = ['count' => 0, 'total' => 0.0];
        $rows = [];

        foreach (array_unique([...$shown, ...array_map(strval(...), array_keys($now)), ...array_map(strval(...), array_keys($then ?? []))]) as $channel) {
            $entry = $now[$channel] ?? $none;
            $rows[] = [
                [$channel === '' ? 'Online, no platform recorded' : (self::CHANNELS[$channel] ?? $channel), 'text'], [$entry['count'], 'count'], [$entry['total'], 'money'],
                [$total > 0 ? round($entry['total'] / $total * 100) : 0, 'percent'],
                ...($then === null ? [] : [[($then[$channel] ?? $none)['total'], 'money'], ...$this->change($entry['total'], ($then[$channel] ?? $none)['total'], 'money')]),
            ];
        }

        return [
            'scope' => 'All recorded sales, including unpaid ones.'.($only === null ? '' : ' Amounts are for the matching products only.'),
            'columns' => ['Channel', 'Sales', 'Total', 'Share', ...($then === null ? [] : ['Compared period', 'Change', 'Change %'])], 'rows' => $rows,
            'total' => [['Total', 'text'], [array_sum(array_column($now, 'count')), 'count'], [$total, 'money'], [$total > 0 ? 100 : 0, 'percent'],
                ...($then === null ? [] : [[$earlier = array_sum(array_column($then, 'total')), 'money'], ...$this->change($total, $earlier, 'money')])],
            'empty' => '',
        ];
    }

    /**
     * @param  Spec  $spec
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function sold(string $entry, array $spec, ?Collection $only): array
    {
        $now = $this->facts->soldPer($entry, $spec['window'], $spec['channel'], $only);
        $then = $spec['compare'] === null ? null : $this->facts->soldPer($entry, $spec['compare'], $spec['channel'], $only);
        $isProduct = $entry === 'product';
        $rows = [];

        foreach ($now + ($then ?? []) as $id => $item) {
            $units = $now[$id]['units'] ?? 0;
            $rows[] = [
                [$item['name'], 'text'], ...($isProduct ? [[$item['category'], 'text']] : []), [$units, 'count'], [$now[$id]['amount'] ?? 0.0, 'money'],
                ...($then === null ? [] : [[$then[$id]['units'] ?? 0, 'count'], ...$this->change($units, $then[$id]['units'] ?? 0, 'count')]),
            ];
        }

        return [
            'scope' => ($isProduct ? 'Every product sold' : 'Every category sold').', most pieces first, including unpaid sales.',
            'columns' => [$isProduct ? 'Product' : 'Category', ...($isProduct ? ['Category'] : []), 'Pieces', 'Amount', ...($then === null ? [] : ['Pieces before', 'Change', 'Change %'])],
            'rows' => $rows,
            'total' => [['Total', 'text'], ...($isProduct ? [['', 'text']] : []), [array_sum(array_column($now, 'units')), 'count'], [array_sum(array_column($now, 'amount')), 'money'],
                ...($then === null ? [] : [[$earlier = array_sum(array_column($then, 'units')), 'count'], ...$this->change(array_sum(array_column($now, 'units')), $earlier, 'count')])],
            'empty' => 'Nothing was sold in this period.',
        ];
    }

    /**
     * @param  Spec  $spec
     * @return array<string, mixed>
     */
    private function busyDays(array $spec): array
    {
        return [
            'scope' => 'Average sales for each day of the week, strongest first. A few weeks of sales are only a rough guide.',
            'columns' => ['Day', 'Sales', 'Average per day'],
            'rows' => array_map(fn (array $day): array => [
                [CarbonImmutable::parse('2026-01-04')->addDays($day['weekday'])->format('l'), 'text'], [$day['count'], 'count'], [$day['average'], 'money'],
            ], $this->facts->byWeekday($spec['window'], $spec['channel'])['weekdays'] ?? []),
            'empty' => 'Nothing was sold in this period.',
        ];
    }

    /**
     * @param  Spec  $spec
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function notSold(array $spec, ?Collection $only, CarbonImmutable $now): array
    {
        $sold = $this->facts->soldPer('product', $spec['window']);
        $newSince = $this->facts->newProductsSince($now);
        $products = $this->activeProducts($only)
            ->filter(fn (Product $product): bool => $product->quantity > 0 && ! isset($sold[$product->id]) && ($product->collection_date === null || $product->collection_date->toDateString() <= $newSince))
            ->sortBy(fn (Product $product): string => ($product->collection_date?->toDateString() ?? '0000').$product->product_name)->values();

        return [
            'scope' => 'Products in stock now with no sale in this period, oldest first. Products collected in the last 14 days are left out.',
            'columns' => ['Product', 'Category', 'Stock', 'Price', 'Stock value', 'Collected'],
            'rows' => $products->map(fn (Product $product): array => [
                [$product->product_name, 'text'], [$product->category?->category_name ?? '', 'text'], [$product->quantity, 'count'], [(float) $product->price, 'money'],
                [round($product->quantity * (float) $product->price, 2), 'money'], [$product->collection_date?->format('M j, Y') ?? 'Not recorded', 'text'],
            ])->all(),
            'empty' => 'Every product in stock was sold at least once in this period, or is still new.',
        ];
    }

    /**
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function lowStock(?Collection $only, CarbonImmutable $now): array
    {
        $sold = $this->facts->unitsSoldRecently($now);

        return [
            'scope' => 'Products at or below their low-stock alert when this file is opened, emptiest first.',
            'columns' => ['Product', 'Category', 'Stock', 'Alert at', 'Sold in 30 days', 'Price'],
            'rows' => $this->activeProducts($only)
                ->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold)
                ->sortBy([['quantity', 'asc'], ['product_name', 'asc']])->values()
                ->map(fn (Product $product): array => [
                    [$product->product_name, 'text'], [$product->category?->category_name ?? '', 'text'], [$product->quantity, 'count'], [$product->low_stock_threshold, 'count'],
                    [$sold[$product->id] ?? 0, 'count'], [(float) $product->price, 'money'],
                ])->all(),
            'empty' => 'No product is low on stock.',
        ];
    }

    /**
     * @param  Collection<int, Product>|null  $only
     * @return array<string, mixed>
     */
    private function stockList(?Collection $only, CarbonImmutable $now): array
    {
        $sold = $this->facts->unitsSoldRecently($now);
        $products = $this->activeProducts($only);

        return [
            'scope' => 'Active products and their stock when this file is opened. Stock value uses the selling price.',
            'columns' => ['Product', 'Category', 'Stock', 'Price', 'Stock value', 'Sold in 30 days'],
            'rows' => $products->map(fn (Product $product): array => [
                [$product->product_name, 'text'], [$product->category?->category_name ?? '', 'text'], [$product->quantity, 'count'], [(float) $product->price, 'money'],
                [round($product->quantity * (float) $product->price, 2), 'money'], [$sold[$product->id] ?? 0, 'count'],
            ])->values()->all(),
            'total' => [['Total', 'text'], ['', 'text'], [(int) $products->sum('quantity'), 'count'], ['', 'text'],
                [round($products->sum(fn (Product $product): float => $product->quantity * (float) $product->price), 2), 'money'], [(int) $products->sum(fn (Product $product): int => $sold[$product->id] ?? 0), 'count']],
            'empty' => 'There are no active products.',
        ];
    }

    /** @return array<string, mixed> The balances without the buyers, who are only on the Unpaid sales page. */
    private function unpaid(): array
    {
        $payments = UnpaidPayment::query()->with('salesTransaction')->where('status', 'pending')->get()
            ->filter(fn (UnpaidPayment $payment): bool => $payment->salesTransaction !== null)
            ->sortBy(fn (UnpaidPayment $payment): string => $payment->salesTransaction->transaction_date->toDateTimeString())->values();

        return [
            'scope' => 'Sales that still have a balance when this file is opened, oldest first. Buyer names are left out; find them by transaction number on the Unpaid sales page.',
            'columns' => ['Transaction', 'Date', 'Type', 'Sale total', 'Paid', 'Balance'],
            'rows' => $payments->map(fn (UnpaidPayment $payment): array => [
                [$payment->salesTransaction->transaction_no, 'text'], [$payment->salesTransaction->transaction_date->timezone('Asia/Manila')->format('M j, Y'), 'text'],
                [$payment->salesTransaction->sale_type === 'walk_in' ? 'Walk-in' : ($payment->salesTransaction->online_platform ?: 'Online'), 'text'],
                [(float) $payment->salesTransaction->total_amount, 'money'], [(float) $payment->amount_paid, 'money'], [(float) $payment->balance, 'money'],
            ])->all(),
            'total' => [['Total', 'text'], ['', 'text'], ['', 'text'], [(float) $payments->sum(fn (UnpaidPayment $payment): float => (float) $payment->salesTransaction->total_amount), 'money'],
                [(float) $payments->sum('amount_paid'), 'money'], [(float) $payments->sum('balance'), 'money']],
            'empty' => 'No sale has an unpaid balance.',
        ];
    }

    /**
     * The short summary at the top of the file, read from the finished sections so it always agrees with them.
     *
     * @param  Spec  $spec
     * @param  array<string, array<string, mixed>>  $sections
     * @return list<string>
     */
    private function points(array $spec, array $sections): array
    {
        $rows = fn (string $name): array => array_map(fn (array $row): array => array_column($row, 0), $sections[$name]['rows'] ?? []);
        $money = fn (float|int $amount): string => '₱'.number_format($amount, 2);
        $count = fn (int $number, string $one, string $many): string => number_format($number).' '.($number === 1 ? $one : $many);
        $points = [];

        if (($totals = $rows('sales_totals')) !== []) {
            $points[] = $totals[1][1] === 0 ? 'Nothing was sold in this period.'
                : 'Total sales: '.$money($totals[0][1]).' from '.$count($totals[1][1], 'sale', 'sales').' ('.$count($totals[3][1], 'piece', 'pieces').').';

            if ($spec['compare'] !== null) {
                $change = $totals[0][3];
                $length = fn (array $window): int => (int) round($window['start']->diffInDays($window['end']));
                [$days, $before] = [$length($spec['window']), $length($spec['compare'])];
                $points[] = ($change == 0 ? 'The same total as ' : $money(abs($change)).($change > 0 ? ' more' : ' less').(is_numeric($totals[0][4]) ? ' ('.abs($totals[0][4]).'%)' : '').' than ')
                    .$this->dates($spec['compare']).($days === $before ? '.' : ', but the periods are not equally long: '.$days.' and '.$count($before, 'day', 'days').'.');
            }
        }

        if (count($days = $rows('sales_by_day')) > 1) {
            $best = max(array_column($days, 2));
            $names = array_column(array_filter($days, fn (array $day): bool => $day[2] === $best), 0);
            $unit = strtolower($sections['sales_by_day']['columns'][0]);
            $points[] = count($names) > 3 ? count($names).' '.$unit.'s tie for the strongest, with '.$money($best).' each.'
                : 'Strongest '.$unit.(count($names) > 1 ? 's' : '').': '.implode(' and ', $names).', with '.$money($best).(count($names) > 1 ? ' each.' : '.');
        }

        if ($spec['channel'] === null && ($channel = collect($rows('sales_by_channel'))->sortByDesc(2)->first()) !== null && $channel[2] > 0) {
            $points[] = $channel[0].' brought in the most: '.$money($channel[2]).', '.$channel[3].'% of sales.';
        }

        foreach (['products_sold' => ['Best seller', 2], 'sales_by_category' => ['Top category', 1]] as $name => [$label, $pieces]) {
            $sold = $rows($name);

            if (count($sold) > 1 && $sold[0][$pieces] > 0) {
                $top = array_column(array_filter($sold, fn (array $row): bool => $row[$pieces] === $sold[0][$pieces]), 0);
                $points[] = count($top) > 3 ? count($top).' '.($name === 'products_sold' ? 'products' : 'categories').' tie for first place, with '.$count($sold[0][$pieces], 'piece', 'pieces').' each.'
                    : $label.': '.implode(' and ', $top).', '.$count($sold[0][$pieces], 'piece', 'pieces').(count($top) > 1 ? ' each.' : '.');
            }
        }

        if (($unsold = $rows('products_not_sold')) !== []) {
            $points[] = $count(count($unsold), 'product', 'products').' in stock had no sale, worth '.$money(array_sum(array_column($unsold, 4))).' at selling price.';
        }

        if (($low = $rows('low_stock')) !== []) {
            $out = count(array_filter($low, fn (array $row): bool => $row[2] <= 0));
            $points[] = $count(count($low), 'product is', 'products are').' low on stock'.($out === 0 ? '.' : ', '.$out.' of them sold out.');
        }

        if (isset($sections['stock_list']) && $sections['stock_list']['rows'] !== []) {
            $total = array_column($sections['stock_list']['total'], 0);
            $points[] = $count(count($sections['stock_list']['rows']), 'active product', 'active products').', '.$count($total[2], 'piece', 'pieces').' in stock, worth '.$money($total[4]).' at selling price.';
        }

        if (($unpaid = $rows('unpaid')) !== []) {
            $points[] = $money(array_sum(array_column($unpaid, 5))).' is still unpaid, from '.$count(count($unpaid), 'sale', 'sales').'.';
        }

        return $points;
    }

    /** @return list<array{float|int|string, string}> The change and its percentage. */
    private function change(float|int $now, float|int $then, string $format): array
    {
        return [[round($now - $then, 2), $format.'_change'], $then > 0 ? [round(($now - $then) / $then * 100), 'percent_change'] : ['-', 'text']];
    }

    /**
     * @param  Collection<int, Product>|null  $only
     * @return Collection<int, Product>
     */
    private function activeProducts(?Collection $only): Collection
    {
        return Product::query()->with('category')->where('status', 'active')
            ->when($only !== null, fn ($query) => $query->whereIn('id', $only->pluck('id')))
            ->orderBy('product_name')->get();
    }

    /** @param Window $window */
    private function isMonthly(array $window): bool
    {
        return $window['start']->diffInDays($window['end']) > self::LONGEST_DAILY_LIST;
    }

    private function follows(string $section, string $option): bool
    {
        return in_array($option, array_slice(self::SECTIONS[$section], 1), true);
    }

    /** @param Spec $spec */
    private function filter(array $spec): string
    {
        return implode(', ', array_filter([implode(' ', $spec['words']), $spec['channel'] === null ? '' : self::CHANNELS[$spec['channel']]]));
    }

    /** @param Spec $spec */
    private function unusedFilter(string $section, array $spec): string
    {
        $unused = array_filter([
            $spec['words'] !== [] && ! $this->follows($section, 'words') ? implode(' ', $spec['words']) : '',
            $spec['channel'] !== null && ! $this->follows($section, 'channel') ? self::CHANNELS[$spec['channel']] : '',
        ]);

        return $unused === [] ? '' : ' This part is not limited to '.implode(' or ', $unused).'.';
    }

    /** @throws InvalidArgumentException */
    private function period(mixed $period, CarbonImmutable $now): string
    {
        if (is_string($period) && preg_match(self::RANGE, trim($period), $range) === 1) {
            $today = $now->setTimezone('Asia/Manila')->toDateString();

            foreach ([$range[1], $range[2]] as $date) {
                [$year, $month, $day] = array_map(intval(...), explode('-', $date));

                if (! checkdate($month, $day, $year)) {
                    throw new InvalidArgumentException('One of those dates does not exist.');
                }
            }

            if ($range[1] > $range[2] || $range[1] > $today) {
                throw new InvalidArgumentException('The dates must start in the past and end after they start.');
            }

            return 'range:'.$range[1].':'.min($range[2], $today);
        }

        try {
            $this->tools->windowFor($period, $now);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($exception->getMessage().' For other dates use YYYY-MM-DD to YYYY-MM-DD.');
        }

        return preg_match('/^month:(\d{4})-(\d{2})$/', $period, $month) === 1 ? 'month:'.(int) $month[2].':'.$month[1] : $period;
    }

    /** @return list<string> */
    private function words(mixed $words): array
    {
        $clean = collect(is_array($words) ? $words : [])->filter(fn (mixed $word): bool => is_string($word))
            ->flatMap(fn (string $word): array => preg_split('/[^\pL\pN]+/u', mb_strtolower($word), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3)->unique()->take(4)->values()->all();

        if ($clean === [] && $words !== [] && $words !== null) {
            throw new InvalidArgumentException('Give a product or category word of three letters or more.');
        }

        return $clean;
    }

    /** @param Window $window */
    private function dates(array $window): string
    {
        $start = $window['start'];
        $last = $window['end']->subDay();

        return match (true) {
            $start->isSameDay($last) => $start->format('M j, Y'),
            $start->day === 1 && $start->isSameMonth($last) && $last->isLastOfMonth() => $start->format('F Y'),
            $start->dayOfYear === 1 && $start->isSameYear($last) && $last->isSameDay($last->endOfYear()) => $start->format('Y'),
            $start->isSameMonth($last) => $start->format('M j').' to '.$last->format('j, Y'),
            $start->isSameYear($last) => $start->format('M j').' to '.$last->format('M j, Y'),
            default => $start->format('M j, Y').' to '.$last->format('M j, Y'),
        };
    }
}
