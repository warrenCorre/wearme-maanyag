<?php

namespace Tests\Feature;

use App\Models\AssistantDailySnapshot;
use App\Models\Embedding;
use App\Models\ProductInventoryRevision;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\AssistantDailySnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class AssistantDailySnapshotServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'synthetic-snapshot-owner@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => '',
            'status' => 'active',
        ]);

        $this->setHistoricalBaseline('2026-11-30 16:00:00');
    }

    public function test_it_captures_exact_sales_and_reconstructed_inventory_for_a_completed_day(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:15:00', '580.00', 'dec3-a');
        $this->createSale('2026-12-03 17:45:00', '430.00', 'dec3-b');
        $this->createSale('2026-12-04 00:01:00', '999.00', 'dec4-a');
        $this->createRevision(1, 'Fictional Jacket', 3, '250.00', '2026-12-02 09:00:00');
        $this->createRevision(2, 'Fictional Jeans', 2, '100.50', '2026-12-03 20:00:00');
        $this->createRevision(3, 'Archived Item', 10, '50.00', '2026-12-03 20:00:00', false);

        $result = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03');
        $snapshot = $result['snapshot'];

        $this->assertSame('captured', $result['action']);
        $this->assertSame('final', $snapshot->status);
        $this->assertSame('scheduled', $snapshot->origin);
        $this->assertSame('exact', $snapshot->sales_accuracy);
        $this->assertSame(2, $snapshot->sales_transaction_count);
        $this->assertSame('1010.00', $snapshot->sales_total);
        $this->assertSame('reconstructed', $snapshot->inventory_accuracy);
        $this->assertSame(2, $snapshot->inventory_product_count);
        $this->assertSame(5, $snapshot->inventory_total_units);
        $this->assertSame('951.00', $snapshot->inventory_stock_value);
        $this->assertSame('observed', $snapshot->unpaid_accuracy);
        $this->assertSame(0, $snapshot->unpaid_pending_count);
        $this->assertSame('0.00', $snapshot->unpaid_outstanding_balance);
        $this->assertNotNull($snapshot->unpaid_observed_at);
        $this->assertNotNull($snapshot->captured_at);
        $this->assertNotNull($snapshot->verified_at);
        $this->assertSame(64, strlen($snapshot->content_hash));
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 1);
    }

    public function test_observed_unpaid_is_never_recorded_as_exact(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $firstSale = $this->createSale('2026-12-03 10:00:00', '680.00', 'unpaid-a');
        $secondSale = $this->createSale('2026-12-03 11:00:00', '500.00', 'unpaid-b');
        $this->createUnpaid($firstSale, '680.00');
        $this->createUnpaid($secondSale, '500.00');

        $snapshot = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03')['snapshot'];

        $this->assertSame('observed', $snapshot->unpaid_accuracy);
        $this->assertSame(2, $snapshot->unpaid_pending_count);
        $this->assertSame('1180.00', $snapshot->unpaid_outstanding_balance);
        $this->assertSame(
            '2026-12-03 16:06:00',
            $snapshot->unpaid_observed_at->utc()->format('Y-m-d H:i:s'),
        );
        $this->assertDatabaseMissing('tbl_assistant_daily_snapshots', ['unpaid_accuracy' => 'exact']);
    }

    public function test_payments_between_midnight_and_the_scheduled_capture_are_observed_not_exact(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '1500.00', 'midnight-payment');
        $this->createUnpaid($sale, '1180.00', '2026-12-04 00:02:00');

        $snapshot = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03')['snapshot'];

        $this->assertSame('observed', $snapshot->unpaid_accuracy);
        $this->assertSame('1180.00', $snapshot->unpaid_outstanding_balance);
        $this->assertSame(
            '2026-12-04 00:06:00',
            $snapshot->unpaid_observed_at->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
        );
    }

    public function test_unpaid_observation_window_is_inclusive_at_0035_manila(): void
    {
        $this->travelToManila('2026-12-04 00:35:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '500.00', 'window-edge');
        $this->createUnpaid($sale, '250.00');

        $snapshot = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03')['snapshot'];

        $this->assertSame('observed', $snapshot->unpaid_accuracy);
        $this->assertSame('250.00', $snapshot->unpaid_outstanding_balance);
    }

    public function test_unpaid_is_unavailable_outside_the_midnight_observation_window(): void
    {
        $this->travelToManila('2026-12-04 00:35:01');
        $sale = $this->createSale('2026-12-03 18:00:00', '500.00', 'late-window');
        $this->createUnpaid($sale, '250.00');

        $snapshot = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03')['snapshot'];

        $this->assertSame('unavailable', $snapshot->unpaid_accuracy);
        $this->assertNull($snapshot->unpaid_pending_count);
        $this->assertNull($snapshot->unpaid_outstanding_balance);
        $this->assertNull($snapshot->unpaid_observed_at);
        $this->assertSame('exact', $snapshot->sales_accuracy);
    }

    public function test_a_missed_capture_cannot_later_reconstruct_unpaid_from_current_rows(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '500.00', 'missed-capture');
        $this->createUnpaid($sale, '250.00');

        $snapshot = app(AssistantDailySnapshotService::class)
            ->captureDay('2026-12-03', 'manual')['snapshot'];

        $this->assertSame('unavailable', $snapshot->unpaid_accuracy);
        $this->assertNull($snapshot->unpaid_pending_count);
        $this->assertNull($snapshot->unpaid_outstanding_balance);
        $this->assertSame('exact', $snapshot->sales_accuracy);
    }

    public function test_backfill_never_reconstructs_unpaid_for_a_missing_historical_day(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '500.00', 'backfill-missing');
        $this->createUnpaid($sale, '250.00');

        $snapshot = app(AssistantDailySnapshotService::class)
            ->captureDay('2026-12-03', 'backfill')['snapshot'];

        $this->assertSame('backfill', $snapshot->origin);
        $this->assertSame('unavailable', $snapshot->unpaid_accuracy);
        $this->assertNull($snapshot->unpaid_outstanding_balance);
        $this->assertSame('exact', $snapshot->sales_accuracy);
    }

    public function test_a_second_capture_is_idempotent_and_preserves_the_first_unpaid_observation(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '1500.00', 'idempotent');
        $unpaid = $this->createUnpaid($sale, '1000.00');
        $service = app(AssistantDailySnapshotService::class);

        $first = $service->captureDay('2026-12-03')['snapshot'];
        $firstObservedAt = $first->unpaid_observed_at->format('Y-m-d H:i:s');

        $this->travelToManila('2026-12-04 00:10:00');
        $unpaid->forceFill(['balance' => '800.00'])->save();

        $second = $service->captureDay('2026-12-03');

        $this->assertSame('skipped', $second['action']);
        $this->assertSame('1000.00', $second['snapshot']->unpaid_outstanding_balance);
        $this->assertSame($firstObservedAt, $second['snapshot']->unpaid_observed_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 1);
    }

    public function test_a_changed_sale_marks_the_snapshot_stale_without_overwriting_final_values(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'stale-base');
        $service = app(AssistantDailySnapshotService::class);
        $original = $service->captureDay('2026-12-03')['snapshot'];

        $this->createSale('2026-12-03 23:00:00', '420.00', 'stale-late');
        $result = $service->captureDay('2026-12-03');
        $stale = $result['snapshot']->fresh();

        $this->assertSame('stale', $result['action']);
        $this->assertSame('stale', $stale->status);
        $this->assertSame(1, $stale->sales_transaction_count);
        $this->assertSame('580.00', $stale->sales_total);
        $this->assertSame($original->content_hash, $stale->content_hash);
        $this->assertNotNull($stale->stale_reason);
        $this->assertNotNull($stale->stale_detected_at);
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 1);
    }

    public function test_reading_a_snapshot_quarantines_it_when_recorded_sales_change(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'read-base');
        $service = app(AssistantDailySnapshotService::class);
        $snapshot = $service->captureDay('2026-12-03')['snapshot'];

        $this->createSale('2026-12-03 23:30:00', '420.00', 'read-late');
        $verified = $service->verifyForRead($snapshot->fresh());

        $this->assertSame('stale', $verified->status);
        $this->assertSame(1, $verified->sales_transaction_count);
        $this->assertSame('580.00', $verified->sales_total);
        $this->assertSame(2, SalesTransaction::query()->count());
        $this->assertSame(2, DB::table('tbl_sales_transactions')->count());
    }

    public function test_backfill_repairs_a_stale_snapshot_and_preserves_unpaid_observation(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'repair-base');
        $sale = SalesTransaction::query()->where('transaction_no', 'SYN-repair-base')->firstOrFail();
        $this->createUnpaid($sale, '180.00');
        $service = app(AssistantDailySnapshotService::class);
        $original = $service->captureDay('2026-12-03')['snapshot'];

        $this->createSale('2026-12-03 23:00:00', '420.00', 'repair-late');
        $stale = $service->captureDay('2026-12-03')['snapshot']->fresh();
        $staleHash = $stale->content_hash;

        $this->travelToManila('2026-12-08 10:00:00');
        $result = $service->captureDay('2026-12-03', 'backfill', true);
        $repaired = $result['snapshot']->fresh();

        $this->assertSame('repaired', $result['action']);
        $this->assertSame('final', $repaired->status);
        $this->assertSame('backfill', $repaired->origin);
        $this->assertSame(2, $repaired->sales_transaction_count);
        $this->assertSame('1000.00', $repaired->sales_total);
        $this->assertSame('observed', $repaired->unpaid_accuracy);
        $this->assertSame(1, $repaired->unpaid_pending_count);
        $this->assertSame('180.00', $repaired->unpaid_outstanding_balance);
        $this->assertSame(
            $original->unpaid_observed_at->format('Y-m-d H:i:s'),
            $repaired->unpaid_observed_at->format('Y-m-d H:i:s'),
        );
        $this->assertSame(1, $repaired->repair_count);
        $this->assertNotNull($repaired->last_repaired_at);
        $this->assertNull($repaired->stale_reason);
        $this->assertNull($repaired->stale_detected_at);
        $this->assertNotSame($staleHash, $repaired->content_hash);
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 1);
    }

    public function test_backfill_does_not_overwrite_a_final_snapshot(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'immutable-base');
        $service = app(AssistantDailySnapshotService::class);
        $original = $service->captureDay('2026-12-03')['snapshot'];

        $this->createSale('2026-12-03 23:00:00', '420.00', 'immutable-late');
        $result = $service->captureDay('2026-12-03', 'backfill', true);
        $snapshot = $result['snapshot']->fresh();

        $this->assertSame('stale', $result['action']);
        $this->assertSame('stale', $snapshot->status);
        $this->assertSame(1, $snapshot->sales_transaction_count);
        $this->assertSame('580.00', $snapshot->sales_total);
        $this->assertSame($original->content_hash, $snapshot->content_hash);
        $this->assertSame(0, $snapshot->repair_count);
    }

    public function test_revalidation_restores_final_only_when_values_match_again(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'revalidate-base');
        $service = app(AssistantDailySnapshotService::class);
        $service->captureDay('2026-12-03');

        $lateSale = $this->createSale('2026-12-03 23:00:00', '420.00', 'revalidate-late');
        $service->captureDay('2026-12-03');
        $lateSale->delete();

        $result = $service->revalidateDay('2026-12-03');
        $snapshot = $result['snapshot']->fresh();

        $this->assertSame('revalidated', $result['action']);
        $this->assertSame('final', $snapshot->status);
        $this->assertSame(1, $snapshot->sales_transaction_count);
        $this->assertSame('580.00', $snapshot->sales_total);
        $this->assertNull($snapshot->stale_reason);
        $this->assertNull($snapshot->stale_detected_at);
    }

    public function test_revalidation_keeps_stale_when_values_still_differ(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'revalidate-stale-base');
        $service = app(AssistantDailySnapshotService::class);
        $service->captureDay('2026-12-03');

        $this->createSale('2026-12-03 23:00:00', '420.00', 'revalidate-stale-late');
        $service->captureDay('2026-12-03');
        $stale = $service->find('2026-12-03');
        $staleHash = $stale->content_hash;

        $result = $service->revalidateDay('2026-12-03');
        $snapshot = $result['snapshot']->fresh();

        $this->assertSame('stale', $result['action']);
        $this->assertSame('stale', $snapshot->status);
        $this->assertSame(1, $snapshot->sales_transaction_count);
        $this->assertSame('580.00', $snapshot->sales_total);
        $this->assertSame($staleHash, $snapshot->content_hash);
    }

    public function test_revalidation_does_not_create_a_missing_snapshot(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');

        $result = app(AssistantDailySnapshotService::class)->revalidateDay('2026-12-03');

        $this->assertSame('missing', $result['action']);
        $this->assertNull($result['snapshot']);
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_inventory_is_unavailable_before_the_first_complete_historical_day(): void
    {
        $this->setHistoricalBaseline('2026-12-04 16:00:00');
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createRevision(1, 'Fictional Jacket', 3, '250.00', '2026-12-03 20:00:00');

        $snapshot = app(AssistantDailySnapshotService::class)->captureDay('2026-12-03')['snapshot'];

        $this->assertSame('exact', $snapshot->sales_accuracy);
        $this->assertSame('unavailable', $snapshot->inventory_accuracy);
        $this->assertNull($snapshot->inventory_product_count);
        $this->assertNull($snapshot->inventory_total_units);
        $this->assertNull($snapshot->inventory_stock_value);
    }

    public function test_marking_stale_invalidates_only_matching_historical_embeddings(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'embedding-base');
        $service = app(AssistantDailySnapshotService::class);
        $snapshot = $service->captureDay('2026-12-03')['snapshot'];

        $this->createEmbedding('historical_inventory_summary', 'historical_inventory_summary:2026-12-03');
        $this->createEmbedding('historical_unpaid_summary', 'historical_unpaid_summary:2026-12-03');
        $this->createEmbedding('historical_inventory_summary', 'historical_inventory_summary:2026-12-02');
        $this->createEmbedding('sales_summary', 'sales_summary:2026-12-03');
        $this->createEmbedding('inventory_summary', 'inventory_summary:2026-12-03');

        $service->markStale($snapshot, 'Synthetic invalidation check.');

        $this->assertDatabaseMissing('tbl_ai_embeddings', [
            'source_key' => 'historical_inventory_summary:2026-12-03',
        ]);
        $this->assertDatabaseMissing('tbl_ai_embeddings', [
            'source_key' => 'historical_unpaid_summary:2026-12-03',
        ]);
        $this->assertDatabaseHas('tbl_ai_embeddings', [
            'source_key' => 'historical_inventory_summary:2026-12-02',
        ]);
        $this->assertDatabaseHas('tbl_ai_embeddings', [
            'source_key' => 'sales_summary:2026-12-03',
        ]);
        $this->assertDatabaseHas('tbl_ai_embeddings', [
            'source_key' => 'inventory_summary:2026-12-03',
        ]);
        $this->assertSame('stale', $snapshot->fresh()->status);
    }

    public function test_an_existing_snapshot_lock_prevents_a_concurrent_capture(): void
    {
        config(['assistant.snapshot_lock_wait_seconds' => 0]);
        $this->travelToManila('2026-12-04 00:06:00');
        $lock = Cache::lock('assistant:daily-snapshot:2026-12-03', 300);
        $this->assertTrue($lock->get());

        try {
            app(AssistantDailySnapshotService::class)->captureDay('2026-12-03');
            $this->fail('A concurrent capture should not run while the date lock is held.');
        } catch (LockTimeoutException) {
            $this->addToAssertionCount(1);
        } finally {
            $lock->release();
        }

        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_only_one_snapshot_row_can_exist_per_date(): void
    {
        AssistantDailySnapshot::factory()->create(['snapshot_date' => '2026-12-03']);

        $this->expectException(QueryException::class);

        AssistantDailySnapshot::factory()->create(['snapshot_date' => '2026-12-03']);
    }

    public function test_current_and_invalid_dates_are_rejected(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $service = app(AssistantDailySnapshotService::class);

        foreach (['2026-12-04', '2026-02-30', 'not-a-date'] as $date) {
            try {
                $service->captureDay($date);
                $this->fail('Expected the date to be rejected: '.$date);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_capture_never_modifies_business_records(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $sale = $this->createSale('2026-12-03 09:00:00', '580.00', 'readonly-sale');
        $unpaid = $this->createUnpaid($sale, '180.00');
        $revision = $this->createRevision(1, 'Fictional Jacket', 3, '250.00', '2026-12-03 20:00:00');

        app(AssistantDailySnapshotService::class)->captureDay('2026-12-03');

        $this->assertSame('580.00', $sale->fresh()->total_amount);
        $this->assertSame('180.00', $unpaid->fresh()->balance);
        $this->assertSame('pending', $unpaid->fresh()->status);
        $this->assertSame(3, $revision->fresh()->quantity);
        $this->assertSame(1, SalesTransaction::query()->count());
        $this->assertSame(1, UnpaidPayment::query()->count());
        $this->assertSame(1, ProductInventoryRevision::query()->whereNotNull('product_id')->count());
    }

    private function travelToManila(string $dateTime): void
    {
        $this->travelTo(CarbonImmutable::parse($dateTime, 'Asia/Manila'));
    }

    private function setHistoricalBaseline(string $recordedAtUtc): void
    {
        $updated = ProductInventoryRevision::query()
            ->whereNull('product_id')
            ->update(['recorded_at' => $recordedAtUtc]);

        if ($updated !== 1) {
            $this->fail('Expected exactly one inventory baseline revision.');
        }
    }

    private function createSale(string $dateTimeManila, string $amount, string $suffix): SalesTransaction
    {
        return SalesTransaction::query()->create([
            'transaction_no' => 'SYN-'.$suffix,
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'total_amount' => $amount,
            'payment_status' => 'paid',
            'recorded_by' => $this->owner->id,
            'transaction_date' => CarbonImmutable::parse($dateTimeManila, 'Asia/Manila')->utc(),
        ]);
    }

    private function createUnpaid(
        SalesTransaction $sale,
        string $balance,
        ?string $paymentDateManila = null,
    ): UnpaidPayment {
        return UnpaidPayment::query()->create([
            'transaction_id' => $sale->id,
            'amount_paid' => '0.00',
            'balance' => $balance,
            'payment_date' => $paymentDateManila === null
                ? null
                : CarbonImmutable::parse($paymentDateManila, 'Asia/Manila')->utc(),
            'status' => 'pending',
            'updated_by' => $this->owner->id,
        ]);
    }

    private function createRevision(
        int $productId,
        string $name,
        int $quantity,
        string $price,
        string $recordedAtManila,
        bool $available = true,
    ): ProductInventoryRevision {
        return ProductInventoryRevision::query()->create([
            'product_id' => $productId,
            'product_code' => 'SYN-'.$productId,
            'product_name' => $name,
            'quantity' => $quantity,
            'price' => $price,
            'available' => $available,
            'recorded_at' => CarbonImmutable::parse($recordedAtManila, 'Asia/Manila')->utc(),
        ]);
    }

    private function createEmbedding(string $sourceType, string $sourceKey): Embedding
    {
        return Embedding::query()->create([
            'source_type' => $sourceType,
            'source_id' => null,
            'source_key' => $sourceKey,
            'reference_date' => '2026-12-03',
            'content_text' => 'Synthetic historical aggregate summary.',
            'embedding_vector' => [1.0, 0.0],
            'content_hash' => hash('sha256', 'Synthetic historical aggregate summary.'),
            'embedding_model' => 'gemini-embedding-001#task-v2',
            'embedding_dimensions' => 2,
        ]);
    }
}
