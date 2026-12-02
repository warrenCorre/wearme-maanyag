<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductInventoryRevision;
use App\Models\User;
use App\Services\AssistantHistoricalInventoryService;
use App\Services\AssistantReportService;
use App\Services\AssistantReportSpec;
use App\Services\InventoryAdjustmentService;
use App\Services\SalesTransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductInventoryHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_revisions_reconstruct_complete_philippine_days_and_exclude_later_changes(): void
    {
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-11-30 14:00:00']);
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'history-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic Tops', 'status' => 'active']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Manila'));
        $product = Product::query()->create([
            'product_code' => 'SYN-HISTORY', 'product_name' => 'Synthetic Shirt', 'category_id' => $category->id,
            'description' => 'Synthetic product.', 'collection_date' => '2026-11-30', 'price' => 100,
            'quantity' => 5, 'low_stock_threshold' => 2, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:59:59', 'Asia/Manila'));
        $product->update(['quantity' => 3]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 00:00:01', 'Asia/Manila'));
        $product->update(['quantity' => 1, 'price' => 120]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Manila'));

        $history = app(AssistantHistoricalInventoryService::class);
        $this->assertSame('2026-12-01', $history->firstCompleteDay()?->toDateString());
        $this->assertFalse($history->canReport(CarbonImmutable::parse('2026-11-30', 'Asia/Manila')));
        $this->assertTrue($history->canReport(CarbonImmutable::parse('2026-12-01', 'Asia/Manila')));
        $this->assertSame(3, $history->snapshot(CarbonImmutable::parse('2026-12-01', 'Asia/Manila'))->firstOrFail()->quantity);

        $spec = AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock'], 'as_of' => '2026-12-01']);
        $report = app(AssistantReportService::class)->build($spec, CarbonImmutable::parse('2026-12-03', 'Asia/Manila'));
        $this->assertSame('2026-12-01', $report['date']);
        $this->assertSame(3, $report['sections'][0]['metrics'][1]['value']);
        $this->assertSame(300.0, $report['sections'][0]['metrics'][2]['value']);
        $this->assertSame([], $report['sections'][2]['rows']);
        $this->assertSame(1, $history->snapshot(CarbonImmutable::parse('2026-12-02', 'Asia/Manila'))->firstOrFail()->quantity);

        $product->update(['status' => 'archived']);
        $product->delete();
        $this->assertDatabaseHas('product_inventory_revisions', ['product_id' => $product->id, 'available' => false]);
        $product->restore();
        $product->update(['status' => 'active']);
        $this->assertTrue((bool) ProductInventoryRevision::query()->where('product_id', $product->id)->latest('id')->value('available'));
    }

    public function test_sales_and_adjustments_are_included_in_dated_stock_history(): void
    {
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-11-30 14:00:00']);
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'history-stock@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic Tops', 'status' => 'active']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'Asia/Manila'));
        $product = Product::query()->create([
            'product_code' => 'SYN-STOCK', 'product_name' => 'Synthetic Shirt', 'category_id' => $category->id,
            'description' => 'Synthetic product.', 'collection_date' => '2026-11-30', 'price' => 100,
            'quantity' => 5, 'low_stock_threshold' => 2, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00', 'Asia/Manila'));
        app(SalesTransactionService::class)->createPaidSale([
            'sale_type' => 'walk_in', 'online_platform' => 'N/A', 'payment_status' => 'paid',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $owner);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Manila'));
        app(InventoryAdjustmentService::class)->adjust($product->fresh(), $owner, [
            'direction' => 'increase', 'quantity' => 2, 'reason_kind' => 'other', 'reason' => 'Synthetic count.',
        ]);

        $history = app(AssistantHistoricalInventoryService::class);
        $this->assertSame(5, $history->snapshot(CarbonImmutable::parse('2026-12-01', 'Asia/Manila'))->firstOrFail()->quantity);
        $this->assertSame(6, $history->snapshot(CarbonImmutable::parse('2026-12-02', 'Asia/Manila'))->firstOrFail()->quantity);
    }
}
