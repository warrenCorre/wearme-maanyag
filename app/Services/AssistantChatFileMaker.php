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

    /** Only the custom report can hold notes, so these take the place of the fixed reports when notes are asked for. */
    private const SECTIONS_WITH_NOTES = [
        'sales' => ['sales_totals', 'sales_by_day', 'products_sold'],
        'stock' => ['low_stock', 'stock_list'],
        'overview' => ['sales_totals', 'low_stock', 'unpaid'],
    ];

    private const NO_NOTES = 'None. The file has figures only, so do not say it holds insights or advice.';

    private const NOTES_GUIDE = 'Write 2 to 4 notes for the Owner, each one or two short sentences: name the exact product, channel or day with its figure from this result, then say one concrete thing to do about it. '
        .'Copy figures exactly, in digits, and use no other number at all: no sums, no discount sizes, no restock amounts, no numbers in words. Do not repeat the main points, do not guess causes, do not say what happened before this period unless the result shows it, and do not mention profit, cost or customers. Use the language the Owner used.';

    public function __construct(private AssistantStoreChatTools $tools, private AssistantReportBuilder $builder, private AssistantFigureCheck $figureCheck) {}

    /** @return array<string, mixed> */
    public function declaration(): array
    {
        return [
            'type' => 'function', 'name' => self::NAME,
            'description' => 'Prepare one report file for the Owner to open from the card under your reply. Reports: '
                .'"custom" (use this for anything specific: any dates, a category, a product, a channel, a comparison, best sellers, items that do not sell, low stock, unpaid sales, a monthly business report; needs sections), '
                .'"sales" (the plain sales report of one whole day, week, month or year: '.self::CONTENTS['sales'].'; needs period), '
                .'"stock" (the full stock file: '.self::CONTENTS['stock'].'), '
                .'"overview" (only today and right now: '.self::CONTENTS['overview'].'; PDF only). '
                .'There is no report of customers, staff, costs or profit. Only the custom report can hold written insights: set with_notes when the Owner asks for insights, advice, recommendations or an analysis in the file.',
            'parameters' => ['type' => 'object', 'properties' => [
                'report' => ['type' => 'string', 'enum' => ['custom', 'sales', 'stock', 'overview']],
                'format' => ['type' => 'string', 'enum' => ['pdf', 'excel'], 'description' => 'Use pdf unless the Owner wants Excel, a spreadsheet or CSV.'],
                'period' => ['type' => 'string', 'description' => 'today, yesterday, this_week, last_week, this_month, last_month, this_year, last_year, month:YYYY-MM or day:YYYY-MM-DD. A custom report also takes last_7_days, last_30_days, last_90_days, or any dates as YYYY-MM-DD to YYYY-MM-DD.'],
                'sections' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(AssistantReportBuilder::SECTIONS)],
                    'description' => 'Custom only. Choose just what was asked. products_sold is the best sellers. For a comparison use sales_totals and products_sold with compare_with. For a business report use sales_totals, sales_by_day, sales_by_channel, products_sold, products_not_sold, low_stock and unpaid. low_stock, stock_list and unpaid show the store right now.'],
                'words' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4, 'description' => 'Custom only. Limits the report to one category or product, such as ["dress"]. Every word must match.'],
                'channel' => ['type' => 'string', 'enum' => array_keys(AssistantReportBuilder::CHANNELS), 'description' => 'Custom only. Limits the report to one channel. To compare channels, use sales_by_channel without this.'],
                'compare_with' => ['type' => 'string', 'description' => 'Always decide this. "none" when no comparison was asked. When the Owner says compare, versus, or "with last month", give that period, such as last_month, or "previous" for the same number of days before. Only the custom report can compare.'],
                'with_notes' => ['type' => 'boolean', 'description' => 'Always decide this. True when the Owner asks for insights, advice, recommendations, suggestions or an analysis with the report, in any language (tambag, sugyot, payo, mungkahi). Otherwise false. The first call returns the figures; then call again with the same options and notes.'],
                'notes' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4, 'description' => 'Your written notes. Leave this out of the first call: notes written before the figures came back are refused.'],
            ], 'required' => ['report', 'format', 'compare_with', 'with_notes']],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  bool  $canWriteNotes  Whether another call can still follow with the notes.
     * @return array{facts: array<string, mixed>, file: array{url: string, name: string, type: string}|null, lookup: string|null, lacks_notes: bool, needs_notes: bool} The lookup names the records the file reads.
     */
    public function make(array $arguments, CarbonImmutable $now, bool $canWriteNotes = true): array
    {
        try {
            $format = $arguments['format'] ?? 'pdf';
            $report = $arguments['report'] ?? null;

            if (! in_array($format, ['pdf', 'excel'], true)) {
                throw new InvalidArgumentException('Files can only be PDF or Excel.');
            }

            if (($arguments['with_notes'] ?? false) === true && isset(self::SECTIONS_WITH_NOTES[$report])) {
                $arguments = [...$arguments, 'sections' => self::SECTIONS_WITH_NOTES[$report], ...($report === 'overview' ? ['period' => 'today'] : [])];
                $report = 'custom';
            }

            if ($format === 'excel' && $report === 'overview') {
                throw new InvalidArgumentException('That report is only available as a PDF. Excel works for the custom, sales and stock reports.');
            }

            if ($report === 'custom') {
                return $this->custom($arguments, $format, $now, $canWriteNotes);
            }

            [$url, $facts] = match ($report) {
                'sales' => $this->sales($arguments, $format, $now),
                'stock' => $this->stock($arguments, $format, $now),
                'overview' => $this->overview($now),
                default => throw new InvalidArgumentException('Choose a report: custom, sales, stock or overview.'),
            };
        } catch (InvalidArgumentException $exception) {
            return ['facts' => ['error' => $exception->getMessage()], 'file' => null, 'lookup' => null, 'lacks_notes' => false, 'needs_notes' => false];
        }

        return [
            'facts' => ['file_ready' => true, 'report' => $report, 'format' => $format === 'pdf' ? 'PDF' : 'Excel',
                ...(isset(self::CONTENTS[$report]) ? ['contains' => self::CONTENTS[$report]] : []), ...$facts, 'notes_in_the_file' => self::NO_NOTES],
            'file' => ['url' => $url, 'name' => $this->name($report, $arguments['period'] ?? null, $now), 'type' => $format === 'pdf' ? 'PDF' : 'Excel'],
            'lookup' => $report === 'sales' ? 'get_sales' : null, 'lacks_notes' => false, 'needs_notes' => false,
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
     * The name on the card and everything Maanyag is told come from the finished report itself.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{facts: array<string, mixed>, file: array{url: string, name: string, type: string}, lookup: string|null, lacks_notes: bool, needs_notes: bool}
     */
    private function custom(array $arguments, string $format, CarbonImmutable $now, bool $canWriteNotes): array
    {
        $spec = $this->builder->specFrom($arguments, $now);
        $report = $this->builder->build($spec, $now);
        $type = $format === 'pdf' ? 'PDF' : 'Excel';
        $reads = array_values(array_unique(array_map(fn (string $section): string => match (true) {
            $section === 'unpaid' => 'get_unpaid',
            in_array($section, ['low_stock', 'stock_list'], true) => 'find_products',
            default => 'get_sales',
        }, $spec['sections'])));
        $given = is_array($arguments['notes'] ?? null) ? $arguments['notes'] : [];
        [$notes, $problem] = $given === [] ? [[], null] : $this->checkedNotes($given, $report);
        $isMissing = $notes === [] && ($given !== [] || ($arguments['with_notes'] ?? false) === true);
        $about = match (true) {
            $notes !== [] => ['notes_in_the_file' => $notes],
            ! $isMissing => ['notes_in_the_file' => self::NO_NOTES],
            $canWriteNotes => ['notes_in_the_file' => 'Not yet. Call make_file again now with exactly the same options plus notes. '.($problem === null ? '' : $problem.' ').self::NOTES_GUIDE],
            default => ['notes_in_the_file' => 'None. The notes could not be checked, so they were left out.'],
        };

        return [
            'facts' => ['file_ready' => true, 'format' => $type, ...$this->builder->describe($report), ...$about],
            'file' => [
                'url' => URL::temporarySignedRoute('assistant.report.custom', now()->addDays(self::LINK_DAYS), [
                    'format' => $format, ...$this->builder->toQuery($spec), ...($notes === [] ? [] : ['notes' => $this->builder->sealNotes($notes, $now)]), 'owner' => Auth::id(),
                ], absolute: false),
                'name' => $report['title'], 'type' => $type,
            ],
            'lookup' => count($reads) === 1 ? $reads[0] : 'get_store_overview',
            'lacks_notes' => $isMissing,
            'needs_notes' => $isMissing && $canWriteNotes,
        ];
    }

    /**
     * All notes go into the file or none do: every figure must stand in the report itself.
     *
     * @param  array<mixed>  $given
     * @param  array<string, mixed>  $report
     * @return array{list<string>, string|null} The notes, or why they were refused.
     */
    private function checkedNotes(array $given, array $report): array
    {
        $notes = collect($given)->filter(fn (mixed $note): bool => is_string($note))
            ->map(fn (string $note): string => trim(preg_replace(['/\*\*|`/u', '/^\s*(?:[-*•]|\d+[.)])\s+/u', '/\bPHP\s?(?=\d)/u', '/\s+/u'], ['', '', '₱', ' '], $note) ?? ''))
            ->filter()->take(4)->values()->all();

        if (count($notes) < 2 || array_filter($notes, fn (string $note): bool => mb_strlen($note) > 280 || preg_match('/https?:|www\.|@|\p{Cc}/u', $note) === 1) !== []) {
            return [[], 'Those notes were refused: give 2 to 4 notes in plain text, each under 280 characters.'];
        }

        if (preg_match('/(?<!\pL)(?:profits?|margins?|puhunan|ganansya)(?!\pL)/iu', implode(' ', $notes)) === 1) {
            return [[], 'Those notes were refused: the records hold no cost or profit, so do not mention them.'];
        }

        if (array_filter($notes, fn (string $note): bool => preg_match('/\d/', $note) !== 1 && ! $this->builder->isNamedIn($report, $note)) !== []) {
            return [[], 'Those notes were refused because at least one is too general: every note must name a product, channel, day or figure from this result.'];
        }

        $wrong = array_values(array_unique(array_merge(...array_map(fn (string $note): array => $this->figureCheck->notIn($note, $this->builder->figuresFor($report, $note)), $notes))));

        return $wrong === [] ? [$notes, null] : [[], 'Those notes were refused because these figures do not belong to what the note names, or are not in the report: '.implode(', ', $wrong).'.'];
    }

    /** "Sales report, November 2026": what the Owner sees on the file. */
    private function name(string $report, mixed $period, CarbonImmutable $now): string
    {
        $title = ['sales' => 'Sales report', 'stock' => 'Stock report', 'overview' => 'Store overview'][$report];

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
            throw new InvalidArgumentException('This report covers one day, week, month or year. Use the custom report for other dates.');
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
