<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\Assistant\AssistantAppGuide;
use App\Services\Assistant\AssistantDailySnapshotService;
use App\Services\Assistant\AssistantPrivacyFilter;
use App\Services\Assistant\AssistantStockAdjustmentService;
use App\Services\Assistant\AssistantStoreFactsService;
use App\Services\CustomerDetailsCleanupService;
use App\Services\RecordsBackupService;
use App\Services\ReportService;
use App\Services\StoreSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SaleRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $jacket;

    private Product $beanie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'Asia/Manila'));
        $this->owner = $this->createUser('store_owner', 'owner@example.test');
        $category = Category::query()->create(['category_name' => 'Fictional Outerwear', 'status' => 'active']);
        [$this->jacket, $this->beanie] = array_map(fn (array $row): Product => Product::query()->create([
            'product_code' => $row[0], 'product_name' => $row[1], 'category_id' => $category->id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => $row[2], 'quantity' => 10, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]), [['FIC-JACKET', 'Fictional Jacket', '300.00'], ['FIC-BEANIE', 'Fictional Beanie', '99.95']]);
    }

    public function test_every_total_follows_a_partial_refund(): void
    {
        $sale = $this->sell([[$this->jacket, 1], [$this->beanie, 3]]);
        $this->assertEveryTotalIs(599.85, 1, 4);

        $this->refund($sale, [$this->beanie->id => 2])->assertSessionHasNoErrors()
            ->assertSessionHas('status', "₱199.90 refunded for sale {$sale->transaction_no}.");

        $this->assertEveryTotalIs(399.95, 1, 2);
        $this->assertSame(9, $this->beanie->fresh()->quantity);
        $this->assertSame(9, $this->jacket->fresh()->quantity);
        $this->assertSame('paid', $sale->fresh()->payment_status);
        $this->assertDatabaseHas('tbl_sale_refunds', ['transaction_id' => $sale->id, 'amount' => '199.90', 'reason' => 'wrong_item', 'restocked' => true, 'refunded_by' => $this->owner->id]);
        $this->assertDatabaseHas('tbl_sale_refund_items', ['product_id' => $this->beanie->id, 'quantity' => 2, 'unit_price' => '99.95', 'subtotal' => '199.90']);
        $this->assertDatabaseHas('tbl_inventory_adjustments', ['product_id' => $this->beanie->id, 'direction' => 'increase', 'quantity' => 2, 'quantity_before' => 7, 'quantity_after' => 9, 'reason_kind' => InventoryAdjustment::REASON_SALE_REFUNDED]);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'sale_refunded', 'subject_id' => $sale->id, 'actor_id' => $this->owner->id]);
        $this->assertSame(0, app(AssistantStockAdjustmentService::class)->report()['totals']['increase_count']);
    }

    public function test_a_full_refund_counts_nowhere_but_stays_in_the_history(): void
    {
        $sale = $this->sell([[$this->jacket, 2]]);

        $this->refund($sale, [$this->jacket->id => 2], 'damage_not_shown', '0')->assertSessionHasNoErrors();

        $this->assertEveryTotalIs(0.0, 0, 0);
        $this->assertSame(8, $this->jacket->fresh()->quantity);
        $this->assertDatabaseCount('tbl_inventory_adjustments', 0);
        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'payment_status' => 'refunded', 'total_amount' => '0.00']);

        foreach ([route('sales'), route('sales', ['range' => 'refunded']), route('sales', ['q' => 'Fictional Jacket'])] as $page) {
            $this->actingAs($this->owner)->get($page)->assertOk()->assertSee($sale->transaction_no)->assertSee('Refund details')->assertViewHas('filteredCount', 1)->assertViewHas('averageSale', 0.0);
        }

        $this->get(route('receipts.download', $sale))->assertNotFound();
        $this->refund($sale, [$this->jacket->id => 1])->assertNotFound();
        $this->delete(route('products.permanent', $this->jacket));
        $this->assertNotNull(Product::withTrashed()->find($this->jacket->id));
    }

    public function test_wrong_requests_change_nothing(): void
    {
        $sale = $this->sell([[$this->jacket, 1], [$this->beanie, 1]]);
        $other = $this->sell([[$this->jacket, 1]]);
        $item = $sale->items()->where('product_id', $this->jacket->id)->sole();
        $valid = ['items' => [$item->id => 1], 'reason' => 'wrong_item', 'restock' => '1', 'expected_total' => '399.95'];

        foreach ([
            ['items' => [$item->id => 2]], ['items' => [$item->id => 0]], ['items' => [$item->id => -1]], ['items' => []],
            ['items' => [$other->items()->sole()->id => 1]], ['reason' => 'changed_mind'], ['restock' => ''], ['expected_total' => '300.00'], ['expected_total' => '1e999'],
        ] as $change) {
            $this->actingAs($this->owner)->from(route('sales'))->post(route('sales.refund', $sale), [...$valid, ...$change])->assertSessionHasErrors();
        }

        $this->actingAs($this->createUser('cashier', 'cashier@example.test'))->post(route('sales.refund', $sale), $valid)->assertForbidden();
        $this->assertDatabaseCount('tbl_sale_refunds', 0);
        $this->assertSame('399.95', $sale->fresh()->total_amount);

        $this->actingAs($this->owner)->post(route('sales.refund', $sale), $valid)->assertSessionHasNoErrors();
        $this->post(route('sales.refund', $sale), $valid)->assertSessionHasErrors(['items' => 'This sale has changed since you opened it. Check it, then try again.']);
        $this->assertDatabaseCount('tbl_sale_refunds', 1);
    }

    public function test_only_paid_sales_can_be_refunded_including_settled_ones(): void
    {
        $sale = $this->sell([[$this->jacket, 1], [$this->beanie, 1]]);
        $payment = UnpaidPayment::query()->create(['transaction_id' => $sale->id, 'amount_paid' => 100, 'balance' => 299.95, 'status' => 'pending', 'updated_by' => $this->owner->id]);
        $sale->update(['payment_status' => 'partially_paid']);
        $this->refund($sale, [$this->jacket->id => 1])->assertSessionHasErrors(['items' => 'Only a paid sale can be refunded.']);

        $payment->update(['amount_paid' => 399.95, 'balance' => 0, 'status' => 'settled', 'payment_date' => now()]);
        $sale->update(['payment_status' => 'paid']);
        $this->refund($sale, [$this->jacket->id => 1])->assertSessionHasNoErrors();

        $this->assertSame('99.95', $sale->fresh()->total_amount);
        $this->get(route('unpaid.receipt', $sale))->assertOk()->assertSee('Refunded Dec 23, 2026')->assertSee('1 × Fictional Jacket');
        $this->get(route('unpaid.receipt.pdf', $sale))->assertOk();
        $this->get(route('unpaid.index', ['tab' => 'history']))->assertOk()->assertSee($sale->transaction_no);
    }

    public function test_receipts_and_the_list_show_a_partial_refund(): void
    {
        $sale = $this->sell([[$this->jacket, 1], [$this->beanie, 1]]);
        $this->refund($sale, [$this->jacket->id => 1]);

        $this->actingAs($this->owner)->get(route('sales'))->assertOk()->assertSee('Partly refunded')->assertSee('data-refund-modal', false);
        $this->get(route('receipts.download', $sale))->assertOk()->assertSeeInOrder(['Fictional Beanie', 'TOTAL', '₱99.95', 'Refunded Dec 23, 2026', '₱300.00', '1 × Fictional Jacket']);
        $this->get(route('receipts.index', $sale))->assertOk()->assertSee('data-receipt-refund', false);
    }

    public function test_a_refund_of_an_older_sale_lowers_its_own_day_and_refreshes_the_saved_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 15:00', 'Asia/Manila'));
        $sale = $this->sell([[$this->jacket, 1], [$this->beanie, 1]]);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'Asia/Manila'));
        $snapshots = app(AssistantDailySnapshotService::class);
        $snapshots->captureDay('2026-12-20', 'manual');

        $this->refund($sale, [$this->jacket->id => 1])->assertSessionHasNoErrors();

        $this->assertEveryTotalIs(0.0, 0, 0);
        $this->assertSame(99.95, app(ReportService::class)->salesReport('daily', CarbonImmutable::parse('2026-12-20', 'Asia/Manila'))['summary']['total_sales']);
        $this->assertDatabaseHas('tbl_assistant_daily_snapshots', ['sales_total' => '99.95', 'status' => 'final']);
    }

    public function test_the_records_backup_lists_refunds_in_the_month_they_happened(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'Asia/Manila'));
        $kept = $this->sell([[$this->jacket, 1], [$this->beanie, 1]]);
        $gone = $this->sell([[$this->jacket, 1]]);
        $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'Asia/Manila'));
        $this->refund($kept, [$this->jacket->id => 1], 'other_agreement', '0');
        $this->refund($gone, [$this->jacket->id => 1]);

        $sections = fn (string $month): array => collect(app(RecordsBackupService::class)->report(CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Manila'))['sections'])->keyBy('name')->all();
        $november = $sections('2026-11');
        $this->assertSame(['Paid, partly refunded', 'Refunded'], array_map(fn (array $row): string => $row[3][0], $november['backup_sales']['rows']));
        $this->assertSame(99.95, $november['backup_sales']['total'][5][0]);
        $this->assertSame([], $november['backup_refunds']['rows']);

        $december = $sections('2026-12');
        $this->assertSame([$kept->transaction_no, $gone->transaction_no], array_map(fn (array $row): string => $row[0][0], $december['backup_refunds']['rows']));
        $this->assertSame(['No', 'Yes'], array_map(fn (array $row): string => $row[5][0], $december['backup_refunds']['rows']));
        $this->assertSame(600.0, $december['backup_refunds']['total'][7][0]);
    }

    public function test_refunded_buyers_stay_private_and_are_cleared_like_other_finished_sales(): void
    {
        $sale = $this->sell([[$this->jacket, 1]]);
        $sale->update(['customer_name' => 'Zenaida Fictional', 'sale_type' => 'online', 'online_platform' => 'Facebook']);
        $this->refund($sale, [$this->jacket->id => 1]);
        $this->assertStringNotContainsString('Zenaida', (string) app(AssistantPrivacyFilter::class)->screen('Did Zenaida Fictional like the jacket?')['text']);

        app(StoreSettingsService::class)->update([StoreSettingsService::CLEAR_CUSTOMER_DETAILS => '6'], $this->owner);
        $this->travel(5)->months();
        $this->assertSame(0, app(CustomerDetailsCleanupService::class)->count());
        $this->travel(2)->months();
        $this->assertSame(1, app(CustomerDetailsCleanupService::class)->clear());
    }

    public function test_maanyag_explains_how_to_refund(): void
    {
        foreach (['how do i refund a sale', 'refund the last sale', 'unsaon pag refund sa sale'] as $question) {
            $answer = app(AssistantAppGuide::class)->find($question, 'en');
            $this->assertSame('refund', $answer['topic'] ?? null, $question);
            $this->assertStringContainsString('**Refund** icon', $answer['message']);
        }
    }

    private function assertEveryTotalIs(float $total, int $sales, int $pieces): void
    {
        $today = CarbonImmutable::now('Asia/Manila');
        $window = ['start' => $today->startOfDay(), 'end' => $today->startOfDay()->addDay()];
        $report = app(ReportService::class)->salesReport('daily', $today)['summary'];
        $snapshot = app(AssistantDailySnapshotService::class)->salesAggregate($today);
        $facts = app(AssistantStoreFactsService::class);

        $this->assertEqualsWithDelta($total, $report['total_sales'], 0.001, 'Reports');
        $this->assertEqualsWithDelta($total, (float) $snapshot['total_sales'], 0.001, 'Daily snapshot');
        $this->assertSame($sales, $snapshot['transaction_count'], 'Sale count');
        $this->assertSame($pieces, array_sum(app(ReportService::class)->soldQuantities('daily', $today)), 'Pieces sold');
        $this->assertSame($pieces, array_sum(array_column($facts->bestSellers($window), 'units')), 'Best sellers');
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee(number_format($total, 2));
        $this->get(route('sales', ['range' => 'today']))->assertOk()->assertViewHas('todayTotal', fn (float $value): bool => abs($value - $total) < 0.001)
            ->assertViewHas('averageSale', fn (float $value): bool => abs($value - ($sales > 0 ? $total / $sales : 0)) < 0.001);
    }

    /** @param list<array{0: Product, 1: int}> $lines */
    private function sell(array $lines): SalesTransaction
    {
        $this->actingAs($this->owner)->post(route('sales.store'), [
            'sale_type' => 'walk_in', 'payment_status' => 'paid',
            'items' => array_map(fn (array $line): array => ['product_id' => $line[0]->id, 'quantity' => $line[1]], $lines),
        ])->assertSessionHasNoErrors();

        return SalesTransaction::query()->latest('id')->firstOrFail();
    }

    /** @param array<int, int> $products Product id and how many came back. */
    private function refund(SalesTransaction $sale, array $products, string $reason = 'wrong_item', string $restock = '1'): TestResponse
    {
        $items = $sale->items()->get()->mapWithKeys(fn ($item): array => [$item->id => $products[$item->product_id] ?? 0])->all();

        return $this->actingAs($this->owner)->from(route('sales'))->post(route('sales.refund', $sale), [
            'items' => $items ?: [1 => 1], 'reason' => $reason, 'restock' => $restock, 'expected_total' => $sale->fresh()?->total_amount ?? '0',
        ]);
    }

    private function createUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
