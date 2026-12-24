<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantStockAdjustmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssistantStockAdjustmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_direction_totals_count_all_recorded_non_sales_adjustments_without_exposing_reasons_or_names(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'synthetic-stock-owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-STOCK', 'product_name' => 'Synthetic Jacket',
            'category_id' => $category->id, 'description' => 'Synthetic item',
            'collection_date' => '2026-11-01', 'price' => '15.00',
            'quantity' => 10, 'low_stock_threshold' => 1, 'image' => '',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        foreach ([
            ['increase', 2, 'Synthetic restock'],
            ['increase', 3, 'Synthetic private contact note'],
            ['decrease', 1, 'Damaged item: Synthetic private reason'],
            ['decrease', 4, 'Synthetic non-damage removal'],
        ] as [$direction, $quantity, $reason]) {
            $product->inventoryAdjustments()->create([
                'adjusted_by' => $owner->id, 'direction' => $direction,
                'quantity' => $quantity, 'quantity_before' => 10,
                'quantity_after' => $direction === 'decrease' ? 10 - $quantity : 10 + $quantity,
                'reason' => $reason,
            ]);
        }

        $product->delete();

        $this->assertSame(
            'Not counting sales, you adjusted stock up **2 times** (**5 items** added) and down **2 times** (**5 items** removed) across all recorded time. Reasons and product details are not shown.',
            app(AssistantStockAdjustmentService::class)->answer(),
        );
    }

    public function test_it_reports_zero_adjustments_without_inventing_movements(): void
    {
        $this->assertSame(
            'Not counting sales, you adjusted stock up **0 times** (**0 items** added) and down **0 times** (**0 items** removed) across all recorded time. Reasons and product details are not shown.',
            app(AssistantStockAdjustmentService::class)->answer(),
        );
    }

    public function test_period_totals_use_philippine_boundaries_across_the_year_change(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'synthetic-month-stock-owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-STOCK-MONTH', 'product_name' => 'Synthetic Jacket',
            'category_id' => $category->id, 'description' => 'Synthetic item',
            'collection_date' => '2025-11-01', 'price' => '15.00',
            'quantity' => 10, 'low_stock_threshold' => 1, 'image' => '',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        foreach ([
            ['2025-11-30 15:59:59', 'increase', 7, 'Synthetic early restock'],
            ['2025-11-30 16:00:00', 'increase', 2, 'Synthetic restock'],
            ['2025-12-31 15:59:59', 'decrease', 3, 'Damaged item: Synthetic private note'],
            ['2025-12-31 16:00:00', 'increase', 4, 'Synthetic current restock'],
            ['2026-01-31 15:59:59', 'decrease', 1, 'Synthetic current removal'],
            ['2026-01-31 16:00:00', 'decrease', 6, 'Synthetic later removal'],
        ] as [$createdAt, $direction, $quantity, $reason]) {
            DB::table('tbl_inventory_adjustments')->insert([
                'product_id' => $product->id, 'adjusted_by' => $owner->id,
                'direction' => $direction, 'quantity' => $quantity,
                'quantity_before' => 10, 'quantity_after' => $direction === 'increase' ? 10 + $quantity : 10 - $quantity,
                'reason' => $reason, 'created_at' => $createdAt,
            ]);
        }

        $product->delete();
        $service = app(AssistantStockAdjustmentService::class);

        $this->assertSame(
            'Not counting sales, you adjusted stock up **1 time** (**4 items** added) and down **1 time** (**1 item** removed) during January 2026. Reasons and product details are not shown.',
            $service->answer('monthly', CarbonImmutable::parse('2026-01-01')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **1 time** (**2 items** added) and down **1 time** (**3 items** removed) during December 2025. Reasons and product details are not shown.',
            $service->answer('monthly', CarbonImmutable::parse('2025-12-01')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **0 times** (**0 items** added) and down **0 times** (**0 items** removed) during October 2025. Reasons and product details are not shown.',
            $service->answer('monthly', CarbonImmutable::parse('2025-10-15')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **1 time** (**4 items** added) and down **1 time** (**3 items** removed) during week of December 29, 2025. Reasons and product details are not shown.',
            $service->answer('weekly', CarbonImmutable::parse('2026-01-01')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **1 time** (**4 items** added) and down **2 times** (**7 items** removed) during 2026. Reasons and product details are not shown.',
            $service->answer('yearly', CarbonImmutable::parse('2026-01-01')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **2 times** (**9 items** added) and down **1 time** (**3 items** removed) during 2025. Reasons and product details are not shown.',
            $service->answer('yearly', CarbonImmutable::parse('2025-12-31')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **1 time** (**4 items** added) and down **0 times** (**0 items** removed) during January 1, 2026. Reasons and product details are not shown.',
            $service->answer('daily', CarbonImmutable::parse('2026-01-01')),
        );
        $this->assertSame(
            'Not counting sales, you adjusted stock up **0 times** (**0 items** added) and down **1 time** (**3 items** removed) during December 31, 2025. Reasons and product details are not shown.',
            $service->answer('daily', CarbonImmutable::parse('2025-12-31')),
        );
    }
}
