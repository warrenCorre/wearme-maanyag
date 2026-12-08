<?php

namespace Tests\Feature;

use App\Models\AssistantDailySnapshot;
use App\Models\ProductInventoryRevision;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\AssistantDailySnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AssistantSnapshotDailyCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'synthetic-snapshot-command@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => '',
            'status' => 'active',
        ]);

        ProductInventoryRevision::query()
            ->whereNull('product_id')
            ->update(['recorded_at' => '2026-11-30 16:00:00']);
    }

    public function test_scheduled_command_captures_yesterday_in_manila(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');

        $exitCode = Artisan::call('assistant:snapshot-daily');
        $output = Artisan::output();

        $snapshot = AssistantDailySnapshot::query()->firstOrFail();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('2026-12-03: Captured a new verified daily snapshot.', $output);
        $this->assertStringContainsString('unpaid observed 0 pending / PHP 0.00', $output);
        $this->assertSame('2026-12-03', $snapshot->snapshot_date->toDateString());
        $this->assertSame('final', $snapshot->status);
        $this->assertSame('scheduled', $snapshot->origin);
    }

    public function test_command_reports_observed_unpaid_as_not_exact_end_of_day(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '1500.00', 'command-observed');
        $this->createUnpaid($sale, '1180.00');

        $exitCode = Artisan::call('assistant:snapshot-daily', ['--date' => '2026-12-03']);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('unpaid observed 1 pending / PHP 1,180.00 at 2026-12-04 00:06 Manila (not exact end-of-day)', $output);
    }

    public function test_backfill_requires_a_bounded_date(): void
    {
        $exitCode = Artisan::call('assistant:snapshot-daily', ['--backfill' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('--backfill requires --date=YYYY-MM-DD', Artisan::output());
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_backfill_and_revalidate_cannot_be_combined(): void
    {
        $exitCode = Artisan::call('assistant:snapshot-daily', [
            '--backfill' => true,
            '--revalidate' => true,
            '--date' => '2026-12-03',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Use either --backfill or --revalidate', Artisan::output());
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_invalid_date_fails_without_creating_a_snapshot(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');

        $exitCode = Artisan::call('assistant:snapshot-daily', ['--date' => '2026-02-30']);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Invalid snapshot date.', Artisan::output());
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_revalidate_without_a_date_reports_counts_without_creating_rows(): void
    {
        $exitCode = Artisan::call('assistant:snapshot-daily', ['--revalidate' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            'Revalidated: 0; stale: 0; missing: 0; failed: 0.',
            Artisan::output(),
        );
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_revalidate_for_a_missing_date_does_not_create_a_snapshot(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');

        $exitCode = Artisan::call('assistant:snapshot-daily', [
            '--revalidate' => true,
            '--date' => '2026-12-03',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            '2026-12-03: No snapshot exists for that date; revalidation does not create one.',
            Artisan::output(),
        );
        $this->assertDatabaseCount('tbl_assistant_daily_snapshots', 0);
    }

    public function test_late_manual_capture_reports_unpaid_as_unavailable(): void
    {
        $this->travelToManila('2026-12-08 10:00:00');
        $sale = $this->createSale('2026-12-03 18:00:00', '1500.00', 'command-late');
        $this->createUnpaid($sale, '1180.00');

        $exitCode = Artisan::call('assistant:snapshot-daily', ['--date' => '2026-12-03']);
        $snapshot = AssistantDailySnapshot::query()->firstOrFail();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('unpaid exact end-of-day unavailable', Artisan::output());
        $this->assertSame('2026-12-03', $snapshot->snapshot_date->toDateString());
        $this->assertSame('manual', $snapshot->origin);
        $this->assertSame('unavailable', $snapshot->unpaid_accuracy);
    }

    public function test_backfill_repairs_a_stale_snapshot_and_preserves_unpaid(): void
    {
        $this->travelToManila('2026-12-04 00:06:00');
        $this->createSale('2026-12-03 09:00:00', '580.00', 'command-repair-base');
        $sale = SalesTransaction::query()->where('transaction_no', 'SYN-command-repair-base')->firstOrFail();
        $this->createUnpaid($sale, '180.00');
        $service = app(AssistantDailySnapshotService::class);
        $service->captureDay('2026-12-03');

        $this->createSale('2026-12-03 23:00:00', '420.00', 'command-repair-late');
        $service->captureDay('2026-12-03');
        $this->assertSame('stale', AssistantDailySnapshot::query()->firstOrFail()->status);

        $this->travelToManila('2026-12-08 10:00:00');
        $exitCode = Artisan::call('assistant:snapshot-daily', [
            '--backfill' => true,
            '--date' => '2026-12-03',
        ]);

        $snapshot = AssistantDailySnapshot::query()->firstOrFail();
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Repaired sales and inventory from recorded data', Artisan::output());
        $this->assertSame('final', $snapshot->status);
        $this->assertSame(2, $snapshot->sales_transaction_count);
        $this->assertSame('observed', $snapshot->unpaid_accuracy);
        $this->assertSame('180.00', $snapshot->unpaid_outstanding_balance);
        $this->assertSame(1, $snapshot->repair_count);
    }

    private function travelToManila(string $dateTime): void
    {
        $this->travelTo(CarbonImmutable::parse($dateTime, 'Asia/Manila'));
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

    private function createUnpaid(SalesTransaction $sale, string $balance): UnpaidPayment
    {
        return UnpaidPayment::query()->create([
            'transaction_id' => $sale->id,
            'amount_paid' => '0.00',
            'balance' => $balance,
            'payment_date' => null,
            'status' => 'pending',
            'updated_by' => $this->owner->id,
        ]);
    }
}
