<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantDamagedAdjustmentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssistantDamagedAdjustmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_only_recorded_damaged_decreases_without_reading_or_echoing_reason_text(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'synthetic-adjustment-owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-ADJUSTMENT', 'product_name' => 'Synthetic item',
            'category_id' => $category->id, 'description' => 'Synthetic item',
            'collection_date' => '2026-11-01', 'price' => '15.00',
            'quantity' => 10, 'low_stock_threshold' => 1, 'image' => '',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        foreach ([
            ['decrease', 2, 'damaged', 'Damaged item: Synthetic private note about buyer'],
            ['decrease', 3, 'damaged', 'Synthetic torn fabric'],
            ['decrease', 4, 'other', 'Damaged item: Synthetic other removal'],
            ['increase', 7, 'other', 'Damaged item: Synthetic mislabeled increase'],
        ] as [$direction, $quantity, $reasonKind, $reason]) {
            $product->inventoryAdjustments()->create([
                'adjusted_by' => $owner->id, 'direction' => $direction,
                'quantity' => $quantity, 'quantity_before' => 10,
                'quantity_after' => $direction === 'decrease' ? 10 - $quantity : 10 + $quantity,
                'reason' => $reason,
                'reason_kind' => $reasonKind,
            ]);
        }

        $product->delete();

        $this->assertSame(
            'You recorded **2 damaged-item adjustments**, removing **5 items** from stock across all recorded time. Reasons and product details are not shown.',
            app(AssistantDamagedAdjustmentService::class)->answer(),
        );
    }

    public function test_it_reports_zero_when_no_damaged_adjustments_exist(): void
    {
        $this->assertSame(
            'You recorded **0 damaged-item adjustments**, removing **0 items** from stock across all recorded time. Reasons and product details are not shown.',
            app(AssistantDamagedAdjustmentService::class)->answer(),
        );
    }

    public function test_one_damaged_adjustment_uses_singular_units_and_decrease(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'synthetic-singular-owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-ONE', 'product_name' => 'Synthetic item',
            'category_id' => $category->id, 'description' => 'Synthetic item',
            'collection_date' => '2026-11-01', 'price' => '15.00',
            'quantity' => 9, 'low_stock_threshold' => 1, 'image' => '',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        $product->inventoryAdjustments()->create([
            'adjusted_by' => $owner->id, 'direction' => 'decrease',
            'quantity' => 1, 'quantity_before' => 10, 'quantity_after' => 9,
            'reason' => 'Damaged item: Synthetic note',
            'reason_kind' => 'damaged',
        ]);

        $this->assertSame(
            'You recorded **1 damaged-item adjustment**, removing **1 item** from stock across all recorded time. Reasons and product details are not shown.',
            app(AssistantDamagedAdjustmentService::class)->answer(),
        );
    }

    public function test_period_totals_respect_philippine_day_and_month_boundaries(): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'synthetic-period-owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-PERIOD', 'product_name' => 'Synthetic item',
            'category_id' => $category->id, 'description' => 'Synthetic item',
            'collection_date' => '2026-09-01', 'price' => '15.00',
            'quantity' => 10, 'low_stock_threshold' => 1, 'image' => '',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        foreach ([
            ['2026-09-30 15:59:59', 6, 'damaged', 'Damaged item: Synthetic earlier'],
            ['2026-09-30 16:00:00', 4, 'damaged', 'Damaged item: Synthetic prior'],
            ['2026-10-31 15:59:59', 1, 'damaged', 'Damaged item: Synthetic prior last day'],
            ['2026-10-31 16:00:00', 2, 'damaged', 'Synthetic current'],
            ['2026-11-14 09:00:00', 8, 'other', 'Damaged item: Synthetic other removal'],
            ['2026-11-30 16:00:00', 3, 'damaged', 'Damaged item: Synthetic later'],
        ] as [$createdAt, $quantity, $reasonKind, $reason]) {
            DB::table('tbl_inventory_adjustments')->insert([
                'product_id' => $product->id, 'adjusted_by' => $owner->id,
                'direction' => 'decrease', 'quantity' => $quantity,
                'quantity_before' => 10, 'quantity_after' => 10 - $quantity,
                'reason' => $reason, 'reason_kind' => $reasonKind,
                'created_at' => $createdAt,
            ]);
        }

        $service = app(AssistantDamagedAdjustmentService::class);

        $this->assertSame(
            'You recorded **1 damaged-item adjustment**, removing **2 items** from stock during November 2026. Reasons and product details are not shown.',
            $service->answer('monthly', CarbonImmutable::parse('2026-11-14')),
        );
        $this->assertSame(
            'You recorded **2 damaged-item adjustments**, removing **5 items** from stock during October 2026. Reasons and product details are not shown.',
            $service->answer('monthly', CarbonImmutable::parse('2026-10-14')),
        );
        $this->assertSame(
            'You recorded **5 damaged-item adjustments**, removing **16 items** from stock across all recorded time. Reasons and product details are not shown.',
            $service->answer(),
        );
        $this->assertSame(
            'You recorded **2 damaged-item adjustments**, removing **3 items** from stock during week of October 26, 2026. Reasons and product details are not shown.',
            $service->answer('weekly', CarbonImmutable::parse('2026-11-01')),
        );
        $this->assertSame(
            'You recorded **5 damaged-item adjustments**, removing **16 items** from stock during 2026. Reasons and product details are not shown.',
            $service->answer('yearly', CarbonImmutable::parse('2026-11-14')),
        );
        $this->assertSame(
            'You recorded **0 damaged-item adjustments**, removing **0 items** from stock during 2025. Reasons and product details are not shown.',
            $service->answer('yearly', CarbonImmutable::parse('2025-12-31')),
        );
        $this->assertSame(
            'You recorded **1 damaged-item adjustment**, removing **2 items** from stock during November 1, 2026. Reasons and product details are not shown.',
            $service->answer('daily', CarbonImmutable::parse('2026-11-01')),
        );
        $this->assertSame(
            'You recorded **1 damaged-item adjustment**, removing **1 item** from stock during October 31, 2026. Reasons and product details are not shown.',
            $service->answer('daily', CarbonImmutable::parse('2026-10-31')),
        );
        $this->assertSame(
            'You recorded **0 damaged-item adjustments**, removing **0 items** from stock during November 14, 2026. Reasons and product details are not shown.',
            $service->answer('daily', CarbonImmutable::parse('2026-11-14')),
        );
    }
}
