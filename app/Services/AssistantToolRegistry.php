<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use RuntimeException;

class AssistantToolRegistry
{
    private const PERIODS = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year'];

    public function __construct(
        private AssistantContextService $contextService,
        private AssistantResponseValidator $responseValidator,
        private AssistantVerifiedFallback $verifiedFallback,
        private AssistantCurrentActivityService $currentActivityService,
        private AssistantStockAdjustmentService $stockAdjustmentService,
        private AssistantDamagedAdjustmentService $damagedAdjustmentService,
        private AssistantLatestUnpaidSaleService $latestUnpaidSaleService,
        private AssistantHistoricalInventoryService $historicalInventory,
        private AssistantDailySnapshotService $dailySnapshots,
        private AssistantSalesCalendarDate $salesCalendarDate,
        private AssistantStoreSignalsService $storeSignalsService,
    ) {}

    /** @return array<string, array{description: string, properties: array<string, array<string, mixed>>, required: list<string>, time_scope: string, local_only: bool}> */
    private function definitions(): array
    {
        $period = ['type' => 'string', 'enum' => self::PERIODS];

        return [
            'sales_summary' => ['description' => 'Recorded overall sales count and total for one Philippine-time period: today, yesterday, this or last week, month, year, or one exact calendar day. For an exact calendar day use period specific_date and date YYYY-MM-DD; infer an omitted year as the most recent occurrence on or before today, and clarify an ambiguous date. No grouping, comparison, customer or product filter.', 'properties' => ['period' => ['type' => 'string', 'enum' => [...self::PERIODS, 'specific_date']], 'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD Philippine day, only with period specific_date.']], 'required' => ['period'], 'time_scope' => 'period', 'local_only' => false],
            'historical_inventory_summary' => ['description' => 'Verified end-of-day inventory aggregate for one completed Philippine calendar date, from the audited daily snapshot: active product count, total units and stock value. Use only for an explicit past date. No current inventory substitution, date range, trend, comparison, grouping, product lookup, or current/future day. If no final snapshot exists, Laravel explains the limit instead of guessing.', 'properties' => ['date' => ['type' => 'string', 'description' => 'YYYY-MM-DD Philippine day. Must be a completed day, not today or a future day.']], 'required' => ['date'], 'time_scope' => 'specific_date', 'local_only' => false],
            'historical_unpaid_summary' => ['description' => 'Verified historical unpaid aggregate for one completed Philippine calendar date, from the audited daily snapshot captured just after midnight: observed pending-sale count and outstanding balance. It is a post-midnight observation, never an exact end-of-day closing balance, and it is unavailable when no valid observation was captured. Use only for an explicit past date. No current unpaid balances, date range, trend, grouping, customer or individual-sale detail.', 'properties' => ['date' => ['type' => 'string', 'description' => 'YYYY-MM-DD Philippine day. Must be a completed day, not today or a future day.']], 'required' => ['date'], 'time_scope' => 'specific_date', 'local_only' => false],
            'store_signals' => ['description' => 'Read-only evidence for an Owner asking what may be behind low sales or how the store is doing. Gives recorded aggregate sales for elapsed days of the current Philippine month and the same starting days of the preceding month, plus current active and low-stock product counts. Labels both windows, including unequal month lengths. These records do not prove a cause or establish whether sales meet a target. No custom period, comparison, forecast, product, customer or individual-sale details. Do not use for a simple sales total request or a requested comparison outside these fixed windows.', 'properties' => [], 'required' => [], 'time_scope' => 'current_month_signals', 'local_only' => true],
            'sales_report_pdf' => ['description' => 'Create an Owner-only PDF file of the overall recorded sales report for one supported Philippine-time period or one exact calendar day. For an exact day use period specific_date and date YYYY-MM-DD; infer an omitted year as the most recent occurrence on or before today, and clarify an ambiguous date. Use only when the Owner explicitly requests PDF, directly or as a continuation of a verified sales summary for the same scope. No Excel, DOCX, comparison, grouping, customer, product, or individual-sale filter. Ask for the measure, format, or period when missing.', 'properties' => ['period' => ['type' => 'string', 'enum' => [...self::PERIODS, 'specific_date']], 'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD Philippine day, only with period specific_date.']], 'required' => ['period'], 'time_scope' => 'period', 'local_only' => true],
            'store_overview_pdf' => ['description' => 'Create an Owner-only PDF of the whole store current overview. It shows today\'s recorded sales and activity in Philippine time, current inventory and low-stock items, current aggregate unpaid balances, scheduled collection dates, and all-time paid best sellers. Each section labels its own scope. No historical whole-store snapshot, selected past period, filter, comparison, individual sale/customer, Excel or DOCX. Use only when the Owner explicitly requests a PDF of the overall store; a broad store question alone is not a file request.', 'properties' => [], 'required' => [], 'time_scope' => 'snapshot', 'local_only' => true],
            'assistant_report' => ['description' => 'Create a custom Owner-only PDF from selected verified store sections. Current sections: inventory_totals, active_products, low_stock, collection_dates, sales_today, unpaid_balances, best_sellers, activity_today, stock_adjustments, damaged_adjustments, store_signals. The store_signals section is a fixed evidence-based sales assessment: elapsed days of the current Philippine month versus the same starting days of the previous month, plus current stock counts, with no causal claim. The two adjustment sections contain all-time aggregate counts and units only; never reasons or product details. For a past inventory PDF only, supply as_of (YYYY-MM-DD Philippine date) and select only inventory_totals, active_products, low_stock, collection_dates as requested. A broad products/inventory PDF selects all four. Past inventory is available only for complete days after product-history recording began; before that, Laravel explains the limit without creating a file. Historical product rows omit category names. Do not silently drop a requested section, period, filter, comparison, private detail or output format. No historical unpaid balances or whole-store snapshot, and no custom sales comparison.', 'properties' => [
                'format' => ['type' => 'string', 'enum' => ['pdf']],
                'sections' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => AssistantReportSpec::SECTIONS], 'minItems' => 1, 'maxItems' => count(AssistantReportSpec::SECTIONS)],
                'as_of' => ['type' => 'string', 'description' => 'Optional past Philippine calendar date YYYY-MM-DD for historical inventory sections only. Use today_philippine from the supplied input to resolve yesterday.'],
            ], 'required' => ['format', 'sections'], 'time_scope' => 'snapshot', 'local_only' => true],
            'inventory_summary' => ['description' => 'Current aggregate product count, units and stock value. No historical period, trend, grouping or individual product lookup.', 'properties' => [], 'required' => [], 'time_scope' => 'snapshot', 'local_only' => false],
            'low_stock' => ['description' => 'Current top ten active products at or below their stock threshold. No historical period, trend, category or product filter.', 'properties' => [], 'required' => [], 'time_scope' => 'snapshot', 'local_only' => false],
            'best_sellers' => ['description' => 'Top five products by units from recorded paid sales, either all-time or in one supported Philippine-time period. No trend, comparison, custom limit or category filter. Supply period only when the Owner requests one.', 'properties' => ['period' => $period], 'required' => [], 'time_scope' => 'optional_period', 'local_only' => false],
            'collection_dates' => ['description' => 'Ten most recently collected active products with recorded collection dates. No user-specified date window, trend or grouping.', 'properties' => [], 'required' => [], 'time_scope' => 'fixed_recent', 'local_only' => false],
            'unpaid_aggregate' => ['description' => 'Current snapshot of aggregate pending-sale count and total outstanding balance, regardless of when each sale began. No historical period, recent-window trend, grouping, customer or individual sale filter.', 'properties' => [], 'required' => [], 'time_scope' => 'snapshot', 'local_only' => false],
            'recent_activity' => ['description' => 'Recorded store activity today in Philippine time only. No other period, grouping or individual record detail.', 'properties' => ['period' => ['type' => 'string', 'enum' => ['today']]], 'required' => ['period'], 'time_scope' => 'today', 'local_only' => false],
            'adjustment_totals' => ['description' => 'Aggregate non-sales stock or damaged-item adjustment totals for all recorded time when no period is supplied, or for one supported period when requested. No grouping or product filter; reasons and product details stay local.', 'properties' => ['kind' => ['type' => 'string', 'enum' => ['stock', 'damaged']], 'period' => $period], 'required' => ['kind'], 'time_scope' => 'optional_period', 'local_only' => true],
            'latest_unpaid_sale' => ['description' => 'Latest individual pending unpaid sale, regardless of requested period or customer. No customer, date-window or status filter. Private details are rendered locally and never returned to Gemini.', 'properties' => [], 'required' => [], 'time_scope' => 'fixed_recent', 'local_only' => true],
        ];
    }

    /** @return list<string>|null */
    public function reportSectionsForVerifiedTopic(?string $topic): ?array
    {
        return match ($topic) {
            'inventory_summary' => ['inventory_totals'],
            'unpaid_summary' => ['unpaid_balances'],
            'current_activity' => ['activity_today'],
            'store_signals' => ['store_signals'],
            default => null,
        };
    }

    /** @param array<string, mixed> $arguments */
    public function supportsRequestedTime(string $name, array $arguments, string $requestedTime): bool
    {
        if ($requestedTime === 'none') {
            return true;
        }

        if ($name === 'assistant_report') {
            if (isset($arguments['as_of'])) {
                return $requestedTime === 'specific_date'
                    || ($requestedTime === 'yesterday' && $arguments['as_of'] === CarbonImmutable::now('Asia/Manila')->subDay()->toDateString());
            }

            return ($requestedTime === 'current' && array_intersect($arguments['sections'] ?? [], ['inventory_totals', 'active_products', 'low_stock', 'collection_dates', 'unpaid_balances']) !== [])
                || ($requestedTime === 'today' && array_intersect($arguments['sections'] ?? [], ['sales_today', 'activity_today']) !== [])
                || ($requestedTime === 'all_time' && ($arguments['sections'] ?? []) !== []
                    && array_diff($arguments['sections'], ['best_sellers', 'stock_adjustments', 'damaged_adjustments']) === []);
        }

        if (in_array($name, ['sales_summary', 'sales_report_pdf'], true) && $requestedTime === 'specific_date') {
            return ($arguments['period'] ?? null) === 'specific_date'
                && $this->salesCalendarDate->validDate($arguments['date'] ?? null, CarbonImmutable::now('Asia/Manila'));
        }

        if (in_array($name, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            $now = CarbonImmutable::now('Asia/Manila');
            $today = $now->toDateString();
            $date = $arguments['date'] ?? null;
            $specificDay = $requestedTime === 'specific_date'
                || ($requestedTime === 'yesterday' && $date === $now->subDay()->toDateString());

            return $specificDay
                && $this->salesCalendarDate->validDate($date, $now)
                && $date < $today;
        }

        if ($requestedTime === 'specific_date') {
            return false;
        }

        $capability = $this->definitions()[$name]['time_scope'] ?? null;

        return match ($capability) {
            'current_month_signals' => in_array($requestedTime, ['current', 'this_month'], true),
            'period', 'today' => ($arguments['period'] ?? null) === $requestedTime,
            'optional_period' => isset($arguments['period'])
                ? $arguments['period'] === $requestedTime : match ($name) {
                    'adjustment_totals' => $requestedTime === 'all_time',
                    'best_sellers' => in_array($requestedTime, ['all_time', 'current'], true),
                    default => $requestedTime === 'current',
                },
            'snapshot', 'all_time' => $requestedTime === 'current',
            'fixed_recent' => $requestedTime === 'fixed_recent',
            default => false,
        };
    }

    /** @return list<array<string, mixed>> */
    public function declarations(): array
    {
        $tools = [];

        foreach ($this->definitions() as $name => $definition) {
            $properties = $definition['properties'];
            $properties['metric_evidence'] = [
                'type' => 'string',
                'description' => 'Exact quote from the current screened turn naming the requested measure. Use an empty string only when the trusted previous store topic supplies the measure.',
            ];
            $required = [...$definition['required'], 'metric_evidence'];

            if (array_key_exists('period', $definition['properties']) && $name !== 'recent_activity') {
                $properties['period_evidence'] = [
                    'type' => 'string',
                    'description' => 'Exact quote from the current screened turn naming this period when period is supplied. Use an empty string only when no period is requested or a trusted pending clarification supplies it.',
                ];
                if (in_array('period', $definition['required'], true)) {
                    $required[] = 'period_evidence';
                }
            }

            if (in_array($name, ['sales_report_pdf', 'store_overview_pdf'], true)) {
                $properties['format_evidence'] = [
                    'type' => 'string',
                    'description' => 'Exact quote PDF from the current screened turn. A generic file request without PDF does not authorize this format.',
                ];
                $required[] = 'format_evidence';
            }

            if (in_array($name, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
                $properties['date_evidence'] = [
                    'type' => 'string',
                    'description' => 'Exact quote from the current screened turn naming the requested past calendar day. Use an empty string only when the trusted previous store date supplies this same date.',
                ];
                $required[] = 'date_evidence';
            }

            $tools[] = [
                'type' => 'function', 'name' => $name, 'description' => $definition['description'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => $required,
                ],
            ];
        }

        return $tools;
    }

    /** @return array{valid: bool, reason: ?string, local_only: bool} */
    public function validate(string $name, mixed $arguments): array
    {
        $definition = $this->definitions()[$name] ?? null;

        if ($definition === null) {
            return ['valid' => false, 'reason' => 'unknown_tool', 'local_only' => false];
        }

        if (! Auth::check() || Auth::user()?->role !== 'store_owner' || Auth::user()?->status !== 'active') {
            return ['valid' => false, 'reason' => 'owner_required', 'local_only' => $definition['local_only']];
        }

        if (! config('services.gemini.allow_conversation', false) || ! config('services.gemini.allow_store_data', false)) {
            return ['valid' => false, 'reason' => 'sharing_disabled', 'local_only' => $definition['local_only']];
        }

        if (! is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
            return ['valid' => false, 'reason' => 'invalid_arguments', 'local_only' => $definition['local_only']];
        }

        if ($name === 'assistant_report') {
            try {
                AssistantReportSpec::fromArguments($arguments);

                return ['valid' => true, 'reason' => null, 'local_only' => true];
            } catch (InvalidArgumentException) {
                return ['valid' => false, 'reason' => 'unsupported_scope', 'local_only' => true];
            }
        }

        if (in_array($name, ['sales_summary', 'sales_report_pdf'], true)) {
            $localOnly = $name === 'sales_report_pdf';
            $period = $arguments['period'] ?? null;
            $date = $arguments['date'] ?? null;
            if ($period === null) {
                return ['valid' => false, 'reason' => 'unsupported_scope', 'local_only' => $localOnly];
            }

            if (! is_string($period) || ! in_array($period, [...self::PERIODS, 'specific_date'], true)) {
                return ['valid' => false, 'reason' => 'unsupported_argument', 'local_only' => $localOnly];
            }

            if (array_diff(array_keys($arguments), ['period', 'date']) !== []
                || ($period === 'specific_date') !== ($date !== null)
                || ($period === 'specific_date' && ! $this->salesCalendarDate->validDate($date, CarbonImmutable::now('Asia/Manila')))) {
                return ['valid' => false, 'reason' => 'unsupported_scope', 'local_only' => $localOnly];
            }

            return ['valid' => true, 'reason' => null, 'local_only' => $localOnly];
        }

        if (in_array($name, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            $date = $arguments['date'] ?? null;
            $today = CarbonImmutable::now('Asia/Manila')->toDateString();

            if (array_diff(array_keys($arguments), ['date']) !== []
                || ! $this->salesCalendarDate->validDate($date, CarbonImmutable::now('Asia/Manila'))
                || $date >= $today) {
                return ['valid' => false, 'reason' => 'unsupported_scope', 'local_only' => false];
            }

            return ['valid' => true, 'reason' => null, 'local_only' => false];
        }

        $keys = array_keys($arguments);

        if (array_diff($keys, array_keys($definition['properties'])) !== [] || array_diff($definition['required'], $keys) !== []) {
            return ['valid' => false, 'reason' => 'unsupported_scope', 'local_only' => $definition['local_only']];
        }

        foreach ($arguments as $key => $value) {
            if (! is_string($value) || ! in_array($value, $definition['properties'][$key]['enum'], true)) {
                return ['valid' => false, 'reason' => 'unsupported_argument', 'local_only' => $definition['local_only']];
            }
        }

        return ['valid' => true, 'reason' => null, 'local_only' => $definition['local_only']];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{answer: array<string, mixed>, facts: array<string, mixed>, local_only: bool}
     */
    public function execute(string $name, array $arguments, ?CarbonInterface $referenceDate = null): array
    {
        $validation = $this->validate($name, $arguments);

        if (! $validation['valid']) {
            throw new InvalidArgumentException($validation['reason'] ?? 'invalid_tool');
        }

        $today = CarbonImmutable::instance($referenceDate ?? CarbonImmutable::now('Asia/Manila'))->setTimezone('Asia/Manila');
        $asOf = $today->toDateString();

        if ($name === 'latest_unpaid_sale') {
            return ['answer' => ['status' => 'answered', 'message' => $this->latestUnpaidSaleService->answer(), 'visit_context' => ['store_topic' => 'unpaid', 'private_detail' => true]], 'facts' => [], 'local_only' => true];
        }

        if ($name === 'recent_activity') {
            $report = $this->currentActivityService->report($today);

            return [
                'answer' => $this->localAnswer($report['message'], 'current_activity', 'recorded_activity', 'Recorded sales, stock adjustments, products, collection dates and settlements', $asOf),
                'facts' => ['current_activity' => $report['totals'], 'as_of' => ['current_activity' => $asOf]],
                'local_only' => false,
            ];
        }

        if ($name === 'store_signals') {
            $report = $this->storeSignalsService->report($today);

            return [
                'answer' => $this->localAnswer($report['message'], 'store_signals', 'store_signals', 'Comparable current and prior month sales, and current stock indicators', $asOf),
                'facts' => ['store_signals' => $report['facts'], 'as_of' => ['store_signals' => $asOf]],
                'local_only' => true,
            ];
        }

        if ($name === 'adjustment_totals') {
            [$period, $date] = isset($arguments['period']) ? $this->period($arguments['period'], $today) : [null, $today];
            $damaged = $arguments['kind'] === 'damaged';
            $report = $damaged
                ? $this->damagedAdjustmentService->report($period, $date)
                : $this->stockAdjustmentService->report($period, $date);
            $sourceType = $damaged ? 'damaged_adjustments' : 'stock_adjustments';

            return [
                'answer' => $this->localAnswer($report['message'], $sourceType, 'inventory_adjustments', $damaged ? 'Recorded damaged-item adjustments' : 'Recorded non-sales stock adjustments', $asOf),
                'facts' => [$sourceType => $report['totals'], 'as_of' => [$sourceType => $asOf]],
                'local_only' => true,
            ];
        }

        if (in_array($name, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            return $this->executeHistoricalSnapshot($name, $arguments['date']);
        }

        if ($name === 'sales_report_pdf') {
            $date = $arguments['period'] === 'specific_date'
                ? CarbonImmutable::parse($arguments['date'], 'Asia/Manila')
                : $this->period($arguments['period'], $today)[1];

            return [
                'answer' => [
                    'status' => 'answered',
                    'message' => 'Your sales PDF for '.($arguments['period'] === 'specific_date'
                        ? $date->format('F j, Y') : str_replace('_', ' ', $arguments['period'])).' is ready to open.',
                    'download' => URL::temporarySignedRoute('assistant.sales.pdf', now()->addMinutes(20), [
                        'period' => $arguments['period'], 'date' => $date->toDateString(), 'owner' => Auth::id(),
                    ], absolute: false),
                    'answer_type' => 'file',
                    'visit_context' => ['intent' => 'sales_summary', 'period' => $arguments['period'], ...($arguments['period'] === 'specific_date' ? ['date' => $arguments['date']] : [])],
                ],
                'facts' => [],
                'local_only' => true,
            ];
        }

        if ($name === 'store_overview_pdf') {
            return [
                'answer' => [
                    'status' => 'answered',
                    'message' => 'Your store overview PDF is ready. It labels today\'s activity and sales, current balances and stock, and all-time best sellers separately.',
                    'download' => URL::temporarySignedRoute('assistant.store.pdf', now()->addMinutes(20), [
                        'date' => $asOf, 'owner' => Auth::id(),
                    ], absolute: false),
                    'answer_type' => 'file',
                    'visit_context' => ['intent' => 'store_overview_pdf'],
                ],
                'facts' => [],
                'local_only' => true,
            ];
        }

        if ($name === 'assistant_report') {
            $spec = AssistantReportSpec::fromArguments($arguments);

            if ($spec->asOf !== null) {
                $availability = $this->historicalInventoryPdfAvailability($spec->asOf);

                if ($availability !== null) {
                    return [
                        'answer' => ['status' => 'clarification', 'message' => $availability],
                        'facts' => [], 'local_only' => true,
                    ];
                }
            }

            return [
                'answer' => [
                    'status' => 'answered',
                    'message' => $spec->asOf === null
                        ? 'Your Maanyag report PDF is ready to open. Each section labels its time scope.'
                        : 'Your inventory PDF for '.$spec->asOf.' is ready to open.',
                    'download' => URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
                        'format' => $spec->format, 'sections' => $spec->encodedSections(),
                        'date' => $asOf, 'owner' => Auth::id(), ...($spec->asOf === null ? [] : ['as_of' => $spec->asOf]),
                    ], absolute: false),
                    'answer_type' => 'file',
                    'visit_context' => ['intent' => 'assistant_report'],
                ],
                'facts' => [],
                'local_only' => true,
            ];
        }

        [$period, $date] = $name === 'sales_summary' && ($arguments['period'] ?? null) === 'specific_date'
            ? ['daily', CarbonImmutable::parse($arguments['date'], 'Asia/Manila')]
            : $this->period($arguments['period'] ?? 'this_month', $today);
        $context = $this->contextService->build($period, $date, $name === 'best_sellers' && isset($arguments['period']) ? $period : null);
        $intent = $name === 'unpaid_aggregate' ? 'unpaid_summary' : $name;
        $facts = match ($intent) {
            'sales_summary' => ['sales' => $context['sales'], 'as_of' => ['sales' => $context['as_of']['sales']]],
            'inventory_summary' => ['inventory' => ['stats' => $context['inventory']['stats']], 'as_of' => ['inventory' => $context['as_of']['inventory']]],
            'low_stock' => ['inventory' => ['low_stock_products' => $context['inventory']['low_stock_products']], 'as_of' => ['inventory' => $context['as_of']['inventory']]],
            'best_sellers' => ['best_sellers' => $context['best_sellers'], 'as_of' => ['best_sellers' => $context['as_of']['best_sellers']]],
            'collection_dates' => ['collection_dates' => $context['collection_dates'], 'as_of' => ['collection_dates' => $context['as_of']['collection_dates']]],
            default => ['unpaid_summary' => $context['unpaid_summary'], 'as_of' => ['unpaid_summary' => $context['as_of']['unpaid_summary']]],
        };
        $sources = $this->responseValidator->allowedSourcesFor($intent, $context);
        $answer = $this->verifiedFallback->answer([
            'intent' => $intent,
            'period' => $period,
            'date' => $date->toDateString(),
            'best_sellers_period' => $name === 'best_sellers' ? ($arguments['period'] ?? null) : null,
        ], $facts, $sources);

        if ($answer === null) {
            throw new RuntimeException('Verified local tool answer is unavailable.');
        }

        if ($name === 'sales_summary') {
            $answer['visit_context']['period'] = $arguments['period'];
            if (isset($arguments['date'])) {
                $answer['visit_context']['date'] = $arguments['date'];
            }
        }

        return ['answer' => $answer, 'facts' => $facts, 'local_only' => false];
    }

    /**
     * @return array{answer: array<string, mixed>, facts: array<string, mixed>, local_only: bool}
     */
    private function executeHistoricalSnapshot(string $name, string $date): array
    {
        $day = CarbonImmutable::parse($date, 'Asia/Manila');
        $label = $day->format('F j, Y');
        $measure = $name === 'historical_inventory_summary' ? 'inventory' : 'unpaid balance';
        $snapshot = $this->dailySnapshots->find($date);

        if ($snapshot === null) {
            return $this->historicalExplanation($name, $date,
                'I don\'t have a verified daily snapshot for '.$label.', so I cannot verify its '.$measure.' without substituting current records.');
        }

        $snapshot = $this->dailySnapshots->verifyForRead($snapshot);

        if (! $snapshot->isFinal()) {
            return $this->historicalExplanation($name, $date,
                'The verified snapshot for '.$label.' is currently '.($snapshot->isStale() ? 'stale' : 'invalid')
                .' because recorded sales or inventory changed after capture. I cannot report its '.$measure.' until it is repaired.');
        }

        if ($name === 'historical_inventory_summary') {
            if (! $snapshot->hasVerifiedInventory()) {
                return $this->historicalExplanation($name, $date,
                    'I cannot verify inventory for '.$label.'. The snapshot has no complete reconstructed inventory aggregate for that day.');
            }

            $productCount = (int) $snapshot->inventory_product_count;
            $totalUnits = (int) $snapshot->inventory_total_units;
            $stockValue = (float) $snapshot->inventory_stock_value;
            $message = 'On '.$label.' Philippine time, the verified end-of-day snapshot recorded '
                .$this->countLabel($productCount, 'active product').', '
                .$this->countLabel($totalUnits, 'unit').' in stock, and PHP '
                .number_format($stockValue, 2).' in stock value.';
            $answer = $this->localAnswer($message, 'historical_inventory_summary', 'historical_inventory_summary', 'Verified historical end-of-day inventory aggregate', $date);
            $answer['visit_context']['date'] = $date;

            return [
                'answer' => $answer,
                'facts' => [
                    'historical_inventory_summary' => [
                        'date' => $date,
                        'product_count' => $productCount,
                        'total_units' => $totalUnits,
                        'stock_value' => $stockValue,
                        'accuracy' => 'reconstructed',
                    ],
                    'as_of' => ['historical_inventory_summary' => $date],
                ],
                'local_only' => false,
            ];
        }

        if (! $snapshot->hasObservableUnpaid() || ($snapshot->unpaid_accuracy === 'observed' && $snapshot->unpaid_observed_at === null)) {
            return $this->historicalExplanation($name, $date,
                'I cannot verify an end-of-day unpaid balance for '.$label.'. No valid post-midnight observation was captured within the allowed window, and current payment records were not used to reconstruct it.');
        }

        $pendingCount = (int) $snapshot->unpaid_pending_count;
        $balance = (float) $snapshot->unpaid_outstanding_balance;
        $observedAt = $snapshot->unpaid_observed_at?->setTimezone('Asia/Manila');

        $message = $snapshot->unpaid_accuracy === 'exact'
            ? 'The verified snapshot for '.$label.' recorded an exact end-of-day closing balance: '.$this->countLabel($pendingCount, 'pending sale').' with PHP '.number_format($balance, 2).' outstanding.'
            : 'The verified snapshot for '.$label.' observed '.$this->countLabel($pendingCount, 'pending sale').' with PHP '.number_format($balance, 2).' outstanding at '
                .$observedAt?->format('g:i A').' on '.$observedAt?->format('F j, Y').' Manila time. This is a post-midnight observation, not an exact closing balance.';
        $answer = $this->localAnswer($message, 'historical_unpaid_summary', 'historical_unpaid_summary', 'Verified historical unpaid observation', $date);
        $answer['visit_context']['date'] = $date;

        return [
            'answer' => $answer,
            'facts' => [
                'historical_unpaid_summary' => [
                    'date' => $date,
                    'pending_count' => $pendingCount,
                    'outstanding_balance' => $balance,
                    'accuracy' => $snapshot->unpaid_accuracy,
                    'observed_at_manila' => $observedAt?->format('Y-m-d H:i'),
                ],
                'as_of' => ['historical_unpaid_summary' => $date],
            ],
            'local_only' => false,
        ];
    }

    /** @return array{answer: array<string, mixed>, facts: array<string, mixed>, local_only: bool} */
    private function historicalExplanation(string $name, string $date, string $message): array
    {
        return [
            'answer' => ['status' => 'clarification', 'message' => $message, 'visit_context' => ['intent' => $name, 'date' => $date]],
            'facts' => [],
            'local_only' => false,
        ];
    }

    private function historicalInventoryPdfAvailability(string $date): ?string
    {
        $label = CarbonImmutable::parse($date, 'Asia/Manila')->format('F j, Y');
        $snapshot = $this->dailySnapshots->find($date);

        if ($snapshot === null) {
            $firstDay = $this->historicalInventory->firstCompleteDay();
            $requestedDay = CarbonImmutable::parse($date, 'Asia/Manila')->startOfDay();

            if ($firstDay === null) {
                return 'I cannot verify inventory for that date yet. Product history has not started.';
            }

            if ($requestedDay->lessThan($firstDay)) {
                return 'I cannot verify inventory for that date. Complete recorded inventory history starts on '.$firstDay->toDateString().' Philippine time.';
            }

            return 'I cannot verify inventory for '.$label.'. No verified daily snapshot exists for that date.';
        }

        $snapshot = $this->dailySnapshots->verifyForRead($snapshot);

        if (! $snapshot->isFinal()) {
            return 'The verified inventory snapshot for '.$label.' is currently '.($snapshot->isStale() ? 'stale' : 'invalid')
                .' because recorded sales or inventory changed after capture. I cannot create its inventory PDF until it is repaired.';
        }

        if (! $snapshot->hasVerifiedInventory()) {
            return 'I cannot verify inventory for '.$label.'. The snapshot has no complete reconstructed inventory aggregate for that day.';
        }

        return null;
    }

    private function countLabel(int $count, string $singular): string
    {
        return $count.' '.$singular.($count === 1 ? '' : 's');
    }

    /** @return array{0: string, 1: CarbonImmutable} */
    private function period(string $label, CarbonImmutable $today): array
    {
        return match ($label) {
            'today' => ['daily', $today], 'yesterday' => ['daily', $today->subDay()],
            'this_week' => ['weekly', $today], 'last_week' => ['weekly', $today->subWeek()],
            'this_month' => ['monthly', $today], 'last_month' => ['monthly', $today->subMonth()],
            'this_year' => ['yearly', $today], 'last_year' => ['yearly', $today->subYear()],
            default => ['monthly', $today],
        };
    }

    /** @return array<string, mixed> */
    private function localAnswer(string $message, string $intent, string $type, string $label, string $asOf): array
    {
        return [
            'status' => 'answered', 'message' => $message,
            'sources' => [['type' => $type, 'label' => $label, 'as_of' => $asOf]],
            'answer_type' => 'fact', 'confidence' => 'high', 'visit_context' => ['intent' => $intent],
        ];
    }
}
