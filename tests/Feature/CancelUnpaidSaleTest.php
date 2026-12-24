<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\Assistant\AssistantDailySnapshotService;
use App\Services\Assistant\AssistantStockAdjustmentService;
use App\Services\DashboardService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancelUnpaidSaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_cancels_an_unpaid_sale_and_its_items_return_to_stock(): void
    {
        [$owner, $jacket] = $this->setUpStore();
        $sale = $this->recordUnpaidSale($owner, $jacket, '0');
        $this->assertSame(2, $jacket->fresh()->quantity);

        $this->actingAs($owner)->patch(route('unpaid.cancel', $sale), ['reason' => 'returned_to_sender'])
            ->assertRedirect(route('unpaid.index'))
            ->assertSessionHas('status');

        $this->assertSame(3, $jacket->fresh()->quantity);
        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'payment_status' => 'cancelled']);
        $this->assertDatabaseHas('tbl_unpaid_payments', [
            'transaction_id' => $sale->id, 'status' => 'cancelled',
            'cancel_reason' => 'returned_to_sender', 'cancelled_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('tbl_inventory_adjustments', [
            'product_id' => $jacket->id, 'direction' => 'increase', 'quantity' => 1,
            'quantity_before' => 2, 'quantity_after' => 3, 'reason_kind' => InventoryAdjustment::REASON_SALE_CANCELLED,
        ]);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'sale_cancelled', 'subject_id' => $sale->id]);
        $this->assertDatabaseCount('tbl_sales_transaction_items', 1);
    }

    public function test_a_cancelled_sale_no_longer_counts_anywhere(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00', 'Asia/Manila'));
        [$owner, $jacket] = $this->setUpStore();
        $sale = $this->recordUnpaidSale($owner, $jacket, '0');
        $today = CarbonImmutable::now('Asia/Manila');

        $this->assertSame(500.0, app(ReportService::class)->salesReport('daily', $today)['summary']['total_sales']);
        $this->actingAs($owner)->patch(route('unpaid.cancel', $sale), ['reason' => 'customer_cancelled']);
        $this->flushSession();

        $this->assertSame(0.0, app(ReportService::class)->salesReport('daily', $today)['summary']['total_sales']);
        $this->assertSame([], app(ReportService::class)->soldQuantities('daily', $today));
        $this->assertSame(0, app(DashboardService::class)->unpaidSummary()['pending_count']);
        $this->assertSame(0, app(AssistantDailySnapshotService::class)->salesAggregate($today)['transaction_count']);
        $this->assertSame(0, app(AssistantStockAdjustmentService::class)->report()['totals']['increase_count']);

        $this->actingAs($owner)->get(route('sales'))->assertOk()->assertDontSee($sale->transaction_no);
        $this->actingAs($owner)->get(route('unpaid.index'))->assertOk()->assertDontSee($sale->transaction_no);
        $this->actingAs($owner)->get(route('unpaid.index', ['tab' => 'cancelled']))
            ->assertOk()->assertSee('Fictional Buyer')->assertSee('Customer cancelled');
        $this->actingAs($owner)->get(route('receipts.download', $sale))->assertNotFound();
    }

    public function test_a_sale_with_any_payment_cannot_be_cancelled(): void
    {
        [$owner, $jacket] = $this->setUpStore();
        $sale = $this->recordUnpaidSale($owner, $jacket, '100.00');

        $this->actingAs($owner)->from(route('unpaid.index'))
            ->patch(route('unpaid.cancel', $sale), ['reason' => 'customer_cancelled'])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'payment_status' => 'partially_paid']);
        $this->assertSame(2, $jacket->fresh()->quantity);
    }

    public function test_cancelling_needs_a_listed_reason_and_the_owner_role(): void
    {
        [$owner, $jacket] = $this->setUpStore();
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $sale = $this->recordUnpaidSale($owner, $jacket, '0');

        $this->actingAs($owner)->from(route('unpaid.index'))
            ->patch(route('unpaid.cancel', $sale), ['reason' => 'changed_my_mind'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($cashier)->patch(route('unpaid.cancel', $sale), ['reason' => 'customer_cancelled'])->assertForbidden();
        $this->actingAs($cashier)->get(route('unpaid.index', ['tab' => 'cancelled']))->assertForbidden();

        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'payment_status' => 'unpaid']);
    }

    public function test_the_cancel_button_shows_only_for_owner_on_unpaid_sales_without_payment(): void
    {
        [$owner, $jacket] = $this->setUpStore();
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $unpaid = $this->recordUnpaidSale($owner, $jacket, '0');
        $partial = $this->recordUnpaidSale($owner, $jacket, '50.00');

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSee(route('unpaid.cancel', $unpaid), false)
            ->assertDontSee(route('unpaid.cancel', $partial), false)
            ->assertSee('data-cancel-from-update', false)
            ->assertSee('data-cancel-from-update', false);
        $this->actingAs($cashier)->get(route('unpaid.index'))
            ->assertOk()
            ->assertDontSee(route('unpaid.cancel', $unpaid), false)
            ->assertDontSee('Cancel sale');
    }

    public function test_owner_sees_two_main_tabs_and_a_small_link_to_cancelled_sales(): void
    {
        [$owner, $jacket] = $this->setUpStore();
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->recordUnpaidSale($owner, $jacket, '0');

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSeeInOrder(['>Unpaid</a>', '>History</a>', 'Cancelled</a>'], false)
            ->assertSee('<h2 class="text-xl font-bold">', false)
            ->assertDontSee('label="Cancel sale"', false);
        $this->actingAs($cashier)->get(route('unpaid.index'))
            ->assertOk()
            ->assertDontSee('Cancelled</a>', false);
    }

    private function recordUnpaidSale(User $owner, Product $product, string $amountPaid): SalesTransaction
    {
        $this->actingAs($owner)->post(route('unpaid.store'), [
            'sale_type' => 'online', 'online_platform' => 'Facebook',
            'products' => [['product_id' => $product->id, 'quantity' => 1]],
            'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000003',
            'amount_paid' => $amountPaid,
        ])->assertSessionHasNoErrors();
        $this->flushSession();

        return SalesTransaction::query()->latest('id')->firstOrFail();
    }

    /** @return array{0: User, 1: Product} */
    private function setUpStore(): array
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $category = Category::query()->create(['category_name' => 'Fictional Outerwear', 'status' => 'active']);
        $jacket = Product::query()->create([
            'product_code' => 'FIC-JACKET', 'product_name' => 'Fictional Jacket', 'category_id' => $category->id,
            'description' => 'Fictional item', 'collection_date' => '2026-12-01', 'price' => '500.00',
            'quantity' => 3, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        return [$owner, $jacket];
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
