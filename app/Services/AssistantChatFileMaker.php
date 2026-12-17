<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Prepares the report file the Owner asked for in a chat.
 *
 * The files are the ones of the Reports page and the Maanyag report, built by this server when the Owner
 * opens them. Gemini only learns which report is ready and its totals, never the link or what is inside.
 */
class AssistantChatFileMaker
{
    public const NAME = 'make_file';

    /** A saved chat is kept for 30 days, so its file button works as long. */
    private const LINK_DAYS = 30;

    /** What is really in each file, so it is never described wrongly. */
    public const CONTENTS = [
        'sales' => 'total sales, number of sales, average sale, a graph, and a table of the sales per day (per hour in a one-day file, per month in a one-year file). No products and no comparison',
        'stock' => 'every active product with price and stock, the low-stock items, and the history of stock changes. With a period it adds the pieces sold per product in that period',
        'overview' => "today's sales and activity, current stock and low stock, unpaid totals, all-time best sellers, and collection dates",
    ];

    private const SECTIONS = ['inventory_totals', 'active_products', 'low_stock', 'collection_dates', 'sales_today', 'unpaid_balances', 'best_sellers', 'store_signals'];

    public function __construct(private AssistantStoreChatTools $tools) {}

    /** @return array<string, mixed> */
    public function declaration(): array
    {
        return [
            'type' => 'function', 'name' => self::NAME,
            'description' => 'Prepare one report file for the Owner to open from the card under your reply. Reports: '
                .'"sales" ('.self::CONTENTS['sales'].'; one day, week, month or year; needs period), '
                .'"stock" ('.self::CONTENTS['stock'].', so use it with a period for best sellers or products sold in a period), '
                .'"overview" ('.self::CONTENTS['overview'].'; PDF only), '
                .'"custom" (chosen sections about the store right now, PDF only; needs sections; best_sellers there is all time). '
                .'There is no report of customers, of one channel, or of two periods side by side.',
            'parameters' => ['type' => 'object', 'properties' => [
                'report' => ['type' => 'string', 'enum' => ['sales', 'stock', 'overview', 'custom']],
                'format' => ['type' => 'string', 'enum' => ['pdf', 'excel'], 'description' => 'Use pdf unless the Owner wants Excel, a spreadsheet or CSV.'],
                'period' => ['type' => 'string', 'description' => 'today, yesterday, this_week, last_week, this_month, last_month, this_year, last_year, month:YYYY-MM or day:YYYY-MM-DD.'],
                'sections' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::SECTIONS]],
            ], 'required' => ['report', 'format']],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{facts: array<string, mixed>, file: array{url: string, name: string, type: string}|null}
     */
    public function make(array $arguments, CarbonImmutable $now): array
    {
        try {
            $format = $arguments['format'] ?? 'pdf';
            $report = $arguments['report'] ?? null;

            if (! in_array($format, ['pdf', 'excel'], true)) {
                throw new InvalidArgumentException('Files can only be PDF or Excel.');
            }

            if ($format === 'excel' && in_array($report, ['overview', 'custom'], true)) {
                throw new InvalidArgumentException('That report is only available as a PDF. Excel works for the sales and stock reports.');
            }

            [$url, $facts] = match ($report) {
                'sales' => $this->sales($arguments, $format, $now),
                'stock' => $this->stock($arguments, $format, $now),
                'overview' => $this->overview($now),
                'custom' => $this->custom($arguments, $now),
                default => throw new InvalidArgumentException('Choose a report: sales, stock, overview or custom.'),
            };
        } catch (InvalidArgumentException $exception) {
            return ['facts' => ['error' => $exception->getMessage()], 'file' => null];
        }

        return [
            'facts' => ['file_ready' => true, 'report' => $report, 'format' => $format === 'pdf' ? 'PDF' : 'Excel',
                ...(isset(self::CONTENTS[$report]) ? ['contains' => self::CONTENTS[$report]] : []), ...$facts],
            'file' => ['url' => $url, 'name' => $this->name($report, $arguments['period'] ?? null, $now), 'type' => $format === 'pdf' ? 'PDF' : 'Excel'],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{string, array<string, mixed>}
     */
    private function sales(array $arguments, string $format, CarbonImmutable $now): array
    {
        $range = $this->range($arguments['period'] ?? null, $now);
        $totals = $this->tools->execute('get_sales', ['period' => $arguments['period']], $now);

        return [
            route('reports.sales.export', ['format' => $format, ...$range], absolute: false),
            ['period' => $totals['period'], 'sales_count' => $totals['sales_count'], 'total' => $totals['total'],
                ...($totals['sales_count'] === 0 ? ['note' => 'Nothing was sold in this period, so the file shows zeros. Tell the Owner.'] : [])],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{string, array<string, mixed>}
     */
    private function stock(array $arguments, string $format, CarbonImmutable $now): array
    {
        $range = isset($arguments['period']) ? $this->range($arguments['period'], $now) : [];

        return [
            route('reports.inventory.export', ['format' => $format, ...$range], absolute: false),
            ['stock' => 'as of when the file is opened', ...($range === [] ? [] : ['pieces_sold_in' => $this->tools->execute('get_sales', ['period' => $arguments['period']], $now)['period']])],
        ];
    }

    /** @return array{string, array<string, mixed>} */
    private function overview(CarbonImmutable $now): array
    {
        return [
            URL::temporarySignedRoute('assistant.store.pdf', now()->addDays(self::LINK_DAYS), ['date' => $now->toDateString(), 'owner' => Auth::id()], absolute: false),
            [],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{string, array<string, mixed>}
     */
    private function custom(array $arguments, CarbonImmutable $now): array
    {
        $sections = is_array($arguments['sections'] ?? null) ? array_values(array_unique(array_filter($arguments['sections'], is_string(...)))) : [];

        if ($sections === [] || array_diff($sections, self::SECTIONS) !== []) {
            throw new InvalidArgumentException('Choose sections from: '.implode(', ', self::SECTIONS).'.');
        }

        $spec = AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => $sections]);

        return [
            URL::temporarySignedRoute('assistant.report', now()->addDays(self::LINK_DAYS), [
                'format' => $spec->format, 'sections' => $spec->encodedSections(), 'date' => $now->toDateString(), 'owner' => Auth::id(),
            ], absolute: false),
            ['sections' => $spec->sections],
        ];
    }

    /** "Sales report, November 2026": what the Owner sees on the file. */
    private function name(string $report, mixed $period, CarbonImmutable $now): string
    {
        $title = ['sales' => 'Sales report', 'stock' => 'Stock report', 'overview' => 'Store overview', 'custom' => 'Store report'][$report];

        if ($period === null || ! in_array($report, ['sales', 'stock'], true)) {
            return $title.', '.$now->format('M j, Y');
        }

        $range = $this->range($period, $now);
        $start = CarbonImmutable::parse($range['date'], 'Asia/Manila');

        return $title.', '.match ($range['period']) {
            'daily' => $start->format('M j, Y'),
            'weekly' => $start->format('M j').' to '.$start->addDays(6)->format('M j, Y'),
            'yearly' => $start->format('Y'),
            default => $start->format('F Y'),
        };
    }

    /**
     * The report period and a date inside it, as the Reports page reads them.
     *
     * @return array{period: string, date: string}
     */
    private function range(mixed $period, CarbonImmutable $now): array
    {
        if (is_string($period) && preg_match('/^last_\d+_days$/', $period) === 1) {
            throw new InvalidArgumentException('A file covers one day, one week, one month or one year. Use the closest one and tell the Owner.');
        }

        $window = $this->tools->windowFor($period, $now);

        return [
            'period' => match (true) {
                in_array($period, ['today', 'yesterday'], true) || str_starts_with($period, 'day:') => 'daily',
                in_array($period, ['this_week', 'last_week'], true) => 'weekly',
                in_array($period, ['this_year', 'last_year'], true) => 'yearly',
                default => 'monthly',
            },
            'date' => $window['start']->toDateString(),
        ];
    }
}
