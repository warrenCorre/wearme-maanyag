<?php

namespace App\Services\Assistant;

use App\Models\AssistantDailySnapshot;
use App\Models\Embedding;
use App\Models\SalesTransaction;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class AssistantDailySnapshotService
{
    private const EMBEDDING_SOURCE_TYPES = [
        'historical_inventory_summary',
        'historical_unpaid_summary',
    ];

    public function __construct(
        private AssistantHistoricalInventoryService $historicalInventory,
        private ReportService $reportService,
    ) {}

    /**
     * Capture one past Philippine day. Existing finalized rows are never
     * overwritten; a mismatch is quarantined as stale unless a controlled
     * backfill repair is explicitly requested.
     *
     * @return array{date: string, action: string, status: string, message: string, snapshot: AssistantDailySnapshot}
     */
    public function captureDay(string $date, string $origin = 'scheduled', bool $allowRepair = false): array
    {
        $day = $this->parseDay($date);

        if (! $this->isPastDay($day)) {
            throw new InvalidArgumentException('Daily snapshots are available only for completed Philippine days.');
        }

        if (! in_array($origin, ['scheduled', 'manual', 'backfill'], true)) {
            throw new InvalidArgumentException('Unsupported snapshot origin.');
        }

        $lock = Cache::lock('assistant:daily-snapshot:'.$date, 300);

        return $lock->block(
            (int) config('assistant.snapshot_lock_wait_seconds', 10),
            fn (): array => $this->captureWithinLock($day, $origin, $allowRepair),
        );
    }

    /**
     * Revalidate one existing snapshot without creating a row or overwriting
     * its values. A stale row can return to final only when the recorded
     * deterministic values match what is already stored.
     *
     * @return array{date: string, action: string, status: string, message: string, snapshot: ?AssistantDailySnapshot}
     */
    public function revalidateDay(string $date): array
    {
        $day = $this->parseDay($date);

        if (! $this->isPastDay($day)) {
            throw new InvalidArgumentException('Daily snapshots are available only for completed Philippine days.');
        }

        $lock = Cache::lock('assistant:daily-snapshot:'.$date, 300);

        return $lock->block((int) config('assistant.snapshot_lock_wait_seconds', 10), function () use ($day): array {
            return DB::transaction(function () use ($day): array {
                $snapshot = AssistantDailySnapshot::query()
                    ->forDate($day->toDateString())
                    ->lockForUpdate()
                    ->first();

                if ($snapshot === null) {
                    return [
                        'date' => $day->toDateString(), 'action' => 'missing', 'status' => 'missing',
                        'message' => 'No snapshot exists for that date; revalidation does not create one.',
                        'snapshot' => null,
                    ];
                }

                $sales = $this->salesAggregate($day);
                $inventory = $this->inventoryAggregate($day);

                if ($this->matchesDeterministicFields($snapshot, $sales, $inventory)) {
                    $snapshot->forceFill([
                        'status' => 'final',
                        'stale_reason' => null,
                        'stale_detected_at' => null,
                        'verified_at' => CarbonImmutable::now('UTC'),
                    ])->save();

                    return [
                        'date' => $snapshot->snapshot_date->toDateString(), 'action' => 'revalidated', 'status' => 'final',
                        'message' => 'Snapshot values match recorded sales and inventory. No values were changed.',
                        'snapshot' => $snapshot->fresh(),
                    ];
                }

                $this->markStale($snapshot, 'Recorded sales or inventory no longer match the stored snapshot.');

                return [
                    'date' => $snapshot->snapshot_date->toDateString(), 'action' => 'stale', 'status' => 'stale',
                    'message' => 'Snapshot values still differ from recorded sales or inventory; it remains blocked.',
                    'snapshot' => $snapshot->fresh(),
                ];
            });
        });
    }

    /**
     * @return array{counts: array<string, int>, results: list<array<string, mixed>>}
     */
    public function revalidateAll(): array
    {
        $counts = ['revalidated' => 0, 'stale' => 0, 'missing' => 0, 'failed' => 0];
        $results = [];

        AssistantDailySnapshot::query()
            ->orderBy('id')
            ->chunkById(100, function ($snapshots) use (&$counts, &$results): void {
                foreach ($snapshots as $snapshot) {
                    try {
                        $result = $this->revalidateDay($snapshot->snapshot_date->toDateString());
                    } catch (Throwable $exception) {
                        Log::error('Assistant daily snapshot revalidation failed', [
                            'date' => $snapshot->snapshot_date->toDateString(),
                            'exception' => $exception::class,
                        ]);
                        $counts['failed']++;
                        $results[] = ['date' => $snapshot->snapshot_date->toDateString(), 'action' => 'failed', 'status' => 'failed'];

                        continue;
                    }

                    $counts[$result['action']] = ($counts[$result['action']] ?? 0) + 1;
                    $results[] = $result;
                }
            });

        return ['counts' => $counts, 'results' => $results];
    }

    /**
     * Verify a stored snapshot before it is used in an answer. Read paths never
     * repair a snapshot; they only quarantine a finalized row whose recorded
     * sales or inventory have since changed.
     */
    public function verifyForRead(AssistantDailySnapshot $snapshot): AssistantDailySnapshot
    {
        if (! $snapshot->isFinal()) {
            return $snapshot;
        }

        return DB::transaction(function () use ($snapshot): AssistantDailySnapshot {
            $locked = AssistantDailySnapshot::query()
                ->whereKey($snapshot->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || ! $locked->isFinal()) {
                return $locked ?? $snapshot;
            }

            $day = $this->parseDay($locked->snapshot_date->toDateString());
            $sales = $this->salesAggregate($day);
            $inventory = $this->inventoryAggregate($day);

            if (! $this->matchesDeterministicFields($locked, $sales, $inventory)) {
                $this->markStale($locked, 'Recorded sales or inventory changed after the snapshot was verified.');

                return $locked->fresh();
            }

            return $locked;
        });
    }

    public function find(string $date): ?AssistantDailySnapshot
    {
        return AssistantDailySnapshot::query()->forDate($date)->first();
    }

    /**
     * @return array{transaction_count: int, total_sales: string}
     */
    public function salesAggregate(CarbonInterface $day): array
    {
        [$start, $end] = $this->reportService->salesRangeUtc('daily', $day);

        $row = DB::table('tbl_sales_transactions')
            ->whereNotIn('payment_status', SalesTransaction::NOT_COUNTED)
            ->where('transaction_date', '>=', $start)
            ->where('transaction_date', '<', $end)
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0.00) as total_sales')
            ->first();

        return [
            'transaction_count' => (int) ($row->transaction_count ?? 0),
            'total_sales' => $this->decimal($row->total_sales ?? 0),
        ];
    }

    /**
     * @return array{product_count: int, total_units: int, stock_value: string}|null
     */
    public function inventoryAggregate(CarbonInterface $day): ?array
    {
        if (! $this->historicalInventory->canReport($day)) {
            return null;
        }

        $products = $this->historicalInventory->snapshot($day);
        $productCount = 0;
        $totalUnits = 0;
        $stockValue = '0.00';

        foreach ($products as $product) {
            $productCount++;
            $quantity = (int) $product->quantity;
            $totalUnits += $quantity;
            $stockValue = bcadd($stockValue, bcmul((string) $quantity, (string) $product->price, 2), 2);
        }

        return [
            'product_count' => $productCount,
            'total_units' => $totalUnits,
            'stock_value' => $this->decimal($stockValue),
        ];
    }

    public function markStale(AssistantDailySnapshot $snapshot, string $reason): void
    {
        $date = $snapshot->snapshot_date->toDateString();

        if (! $snapshot->isStale()) {
            $snapshot->forceFill([
                'status' => 'stale',
                'stale_reason' => mb_substr($reason, 0, 255),
                'stale_detected_at' => CarbonImmutable::now('UTC'),
            ])->save();

            Log::warning('Assistant daily snapshot marked stale', [
                'date' => $date,
                'reason' => $reason,
                'content_hash' => $snapshot->content_hash,
            ]);
        }

        $this->invalidateEmbeddings($date);
    }

    public function invalidateEmbeddings(string $date): void
    {
        try {
            Embedding::query()
                ->whereIn('source_type', self::EMBEDDING_SOURCE_TYPES)
                ->whereIn('source_key', [
                    'historical_inventory_summary:'.$date,
                    'historical_unpaid_summary:'.$date,
                ])
                ->delete();
        } catch (Throwable $exception) {
            Log::warning('Assistant historical embedding invalidation failed', [
                'date' => $date,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * @return array{date: string, action: string, status: string, message: string, snapshot: AssistantDailySnapshot}
     */
    private function captureWithinLock(CarbonImmutable $day, string $origin, bool $allowRepair): array
    {
        return DB::transaction(function () use ($day, $origin, $allowRepair): array {
            $date = $day->toDateString();
            $snapshot = AssistantDailySnapshot::query()
                ->forDate($date)
                ->lockForUpdate()
                ->first();

            $sales = $this->salesAggregate($day);
            $inventory = $this->inventoryAggregate($day);

            if ($snapshot === null) {
                $unpaid = $this->unpaidObservation($day, $origin);
                $payload = $this->payloadForValues($date, $sales, $inventory, $unpaid);
                $now = CarbonImmutable::now('UTC');

                $snapshot = AssistantDailySnapshot::query()->create([
                    'snapshot_date' => $date,
                    'sales_transaction_count' => $sales['transaction_count'],
                    'sales_total' => $sales['total_sales'],
                    'sales_accuracy' => 'exact',
                    'inventory_product_count' => $inventory['product_count'] ?? null,
                    'inventory_total_units' => $inventory['total_units'] ?? null,
                    'inventory_stock_value' => $inventory['stock_value'] ?? null,
                    'inventory_accuracy' => $inventory === null ? 'unavailable' : 'reconstructed',
                    'unpaid_pending_count' => $unpaid['pending_count'],
                    'unpaid_outstanding_balance' => $unpaid['outstanding_balance'],
                    'unpaid_observed_at' => $unpaid['observed_at'],
                    'unpaid_accuracy' => $unpaid['accuracy'],
                    'status' => 'final',
                    'content_hash' => $this->hashPayload($payload),
                    'origin' => $origin,
                    'captured_at' => $now,
                    'verified_at' => $now,
                ]);

                Log::info('Assistant daily snapshot captured', [
                    'date' => $date,
                    'origin' => $origin,
                    'sales_accuracy' => 'exact',
                    'inventory_accuracy' => $snapshot->inventory_accuracy,
                    'unpaid_accuracy' => $snapshot->unpaid_accuracy,
                ]);

                return $this->result($snapshot, 'captured', 'Captured a new verified daily snapshot.');
            }

            if ($this->matchesDeterministicFields($snapshot, $sales, $inventory)) {
                return $this->result($snapshot, 'skipped', 'Snapshot already matches recorded sales and inventory; no changes.');
            }

            if (! $allowRepair) {
                $this->markStale($snapshot, 'Recorded sales or inventory no longer match the stored snapshot.');

                return $this->result($snapshot->fresh(), 'stale', 'Snapshot differs from recorded data and was marked stale; no values were overwritten.');
            }

            if ($snapshot->isFinal()) {
                $this->markStale($snapshot, 'Recorded sales or inventory no longer match the stored snapshot.');

                return $this->result($snapshot->fresh(), 'stale', 'Final snapshots are immutable; the mismatch was marked stale instead of overwritten.');
            }

            $oldHash = $snapshot->content_hash;
            $unpaid = [
                'pending_count' => $snapshot->unpaid_pending_count,
                'outstanding_balance' => $snapshot->unpaid_outstanding_balance,
                'observed_at' => $snapshot->unpaid_observed_at,
                'accuracy' => $snapshot->unpaid_accuracy,
            ];
            $payload = $this->payloadForValues($date, $sales, $inventory, $unpaid);
            $now = CarbonImmutable::now('UTC');

            $snapshot->forceFill([
                'sales_transaction_count' => $sales['transaction_count'],
                'sales_total' => $sales['total_sales'],
                'sales_accuracy' => 'exact',
                'inventory_product_count' => $inventory['product_count'] ?? null,
                'inventory_total_units' => $inventory['total_units'] ?? null,
                'inventory_stock_value' => $inventory['stock_value'] ?? null,
                'inventory_accuracy' => $inventory === null ? 'unavailable' : 'reconstructed',
                'status' => 'final',
                'content_hash' => $this->hashPayload($payload),
                'origin' => 'backfill',
                'stale_reason' => null,
                'stale_detected_at' => null,
                'repair_count' => $snapshot->repair_count + 1,
                'last_repaired_at' => $now,
                'verified_at' => $now,
            ])->save();

            $this->invalidateEmbeddings($date);

            Log::warning('Assistant daily snapshot repaired', [
                'date' => $date,
                'old_hash' => $oldHash,
                'new_hash' => $snapshot->content_hash,
                'repair_count' => $snapshot->repair_count,
                'unpaid_accuracy' => $snapshot->unpaid_accuracy,
            ]);

            return $this->result($snapshot->fresh(), 'repaired', 'Repaired sales and inventory from recorded data; the unpaid observation was preserved.');
        });
    }

    /**
     * @param  array{transaction_count: int, total_sales: string}  $sales
     * @param  array{product_count: int, total_units: int, stock_value: string}|null  $inventory
     * @return array{pending_count: ?int, outstanding_balance: ?string, observed_at: ?CarbonImmutable, accuracy: string}
     */
    private function unpaidObservation(CarbonImmutable $day, string $origin): array
    {
        $unavailable = [
            'pending_count' => null,
            'outstanding_balance' => null,
            'observed_at' => null,
            'accuracy' => 'unavailable',
        ];

        if ($origin === 'backfill') {
            return $unavailable;
        }

        $now = CarbonImmutable::now('Asia/Manila');
        $windowStart = $day->addDay()->startOfDay();
        $windowEnd = $windowStart->addMinutes((int) config('assistant.snapshot_unpaid_observation_window_minutes', 35));

        if ($now->lessThan($windowStart) || $now->greaterThan($windowEnd)) {
            return $unavailable;
        }

        $row = DB::table('tbl_unpaid_payments')
            ->where('status', 'pending')
            ->selectRaw('COUNT(*) as pending_count')
            ->selectRaw('COALESCE(SUM(balance), 0.00) as outstanding_balance')
            ->first();

        return [
            'pending_count' => (int) ($row->pending_count ?? 0),
            'outstanding_balance' => $this->decimal($row->outstanding_balance ?? 0),
            'observed_at' => $now->utc(),
            'accuracy' => 'observed',
        ];
    }

    /**
     * @param  array{transaction_count: int, total_sales: string}  $sales
     * @param  array{product_count: int, total_units: int, stock_value: string}|null  $inventory
     * @param  array{pending_count: ?int, outstanding_balance: ?string, observed_at: ?CarbonImmutable, accuracy: string}  $unpaid
     * @return array<string, mixed>
     */
    private function payloadForValues(string $date, array $sales, ?array $inventory, array $unpaid): array
    {
        return [
            'date' => $date,
            'sales' => [
                'count' => $sales['transaction_count'],
                'total' => $sales['total_sales'],
                'accuracy' => 'exact',
            ],
            'inventory' => $inventory === null
                ? ['accuracy' => 'unavailable']
                : [
                    'count' => $inventory['product_count'],
                    'units' => $inventory['total_units'],
                    'value' => $inventory['stock_value'],
                    'accuracy' => 'reconstructed',
                ],
            'unpaid' => [
                'count' => $unpaid['pending_count'],
                'balance' => $unpaid['outstanding_balance'],
                'accuracy' => $unpaid['accuracy'],
                'observed_at' => $unpaid['observed_at']?->format('Y-m-d H:i:s'),
            ],
        ];
    }

    /**
     * @param  array{transaction_count: int, total_sales: string}  $sales
     * @param  array{product_count: int, total_units: int, stock_value: string}|null  $inventory
     */
    private function matchesDeterministicFields(AssistantDailySnapshot $snapshot, array $sales, ?array $inventory): bool
    {
        if ($snapshot->sales_accuracy !== 'exact'
            || $snapshot->sales_transaction_count !== $sales['transaction_count']
            || bccomp((string) $snapshot->sales_total, $sales['total_sales'], 2) !== 0) {
            return false;
        }

        if ($inventory === null) {
            return $snapshot->inventory_accuracy === 'unavailable'
                && $snapshot->inventory_product_count === null
                && $snapshot->inventory_total_units === null
                && $snapshot->inventory_stock_value === null;
        }

        return $snapshot->inventory_accuracy === 'reconstructed'
            && $snapshot->inventory_product_count === $inventory['product_count']
            && $snapshot->inventory_total_units === $inventory['total_units']
            && bccomp((string) $snapshot->inventory_stock_value, $inventory['stock_value'], 2) === 0;
    }

    /** @param array<string, mixed> $payload */
    private function hashPayload(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function decimal(mixed $value): string
    {
        return bcadd((string) $value, '0', 2);
    }

    private function parseDay(string $date): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');

        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Invalid snapshot date.');
        }

        return $day->startOfDay();
    }

    private function isPastDay(CarbonImmutable $day): bool
    {
        return $day->lessThan(CarbonImmutable::now('Asia/Manila')->startOfDay());
    }

    /** @return array{date: string, action: string, status: string, message: string, snapshot: AssistantDailySnapshot} */
    private function result(AssistantDailySnapshot $snapshot, string $action, string $message): array
    {
        return [
            'date' => $snapshot->snapshot_date->toDateString(),
            'action' => $action,
            'status' => $snapshot->status,
            'message' => $message,
            'snapshot' => $snapshot,
        ];
    }
}
