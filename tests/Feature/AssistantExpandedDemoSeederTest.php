<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\StoreActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AssistantBrowserDemoSeeder;
use Database\Seeders\AssistantExpandedDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AssistantExpandedDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_expansion_adds_dated_fictional_records_without_changing_original_demo_records(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 08:00:00', 'UTC'));
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->createOwner();
        $this->seedOriginal();
        $originalQuantity = Product::query()->where('product_code', 'DEMO-JACKET')->value('quantity');

        $this->seedExpanded();

        $this->assertDatabaseCount('tbl_categories', 6);
        $this->assertDatabaseCount('tbl_products', 11);
        $this->assertDatabaseCount('tbl_sales_transactions', 19);
        $this->assertDatabaseCount('tbl_unpaid_payments', 6);
        $this->assertDatabaseCount('tbl_inventory_adjustments', 5);
        $this->assertSame($originalQuantity, Product::query()->where('product_code', 'DEMO-JACKET')->value('quantity'));
        $this->assertDatabaseHas('tbl_products', ['product_code' => 'DEMO2-TOTE', 'quantity' => 5]);
        $this->assertDatabaseHas('tbl_products', ['product_code' => 'DEMO2-CARDIGAN', 'quantity' => 4]);
        $this->assertDatabaseHas('tbl_sales_transactions', ['transaction_no' => 'WM-DEMO2-PARTIAL', 'payment_status' => 'partially_paid']);
        $this->assertDatabaseHas('tbl_sales_transactions', ['transaction_no' => 'WM-DEMO2-SETTLED', 'payment_status' => 'paid']);
        $this->assertSame(13, SalesTransaction::query()->where('transaction_no', 'like', 'WM-DEMO2-%')->count());
        $this->assertSame(2, SalesTransaction::query()->whereIn('transaction_no', ['WM-DEMO2-10', 'WM-DEMO2-SETTLED'])->whereDate('transaction_date', '2026-12-04')->count());
        $this->assertSame(6, StoreActivity::query()->where('event_type', 'product_created')->count());
    }

    public function test_reseeding_refuses_to_duplicate_or_overwrite_the_expansion(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 08:00:00', 'UTC'));
        Storage::fake('public');
        $this->createOwner();
        $this->seedOriginal();
        $this->seedExpanded();
        $originalQuantity = Product::query()->where('product_code', 'DEMO2-TOTE')->value('quantity');

        try {
            $this->seedExpanded();
            $this->fail('The expansion must not be seeded twice.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('nothing was changed', $exception->getMessage());
        }

        $this->assertDatabaseCount('tbl_products', 11);
        $this->assertDatabaseCount('tbl_sales_transactions', 19);
        $this->assertSame($originalQuantity, Product::query()->where('product_code', 'DEMO2-TOTE')->value('quantity'));
    }

    private function createOwner(): void
    {
        User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'expanded-fixture-owner@example.test',
            'password' => 'not-a-live-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => 'default-profile.png',
            'status' => 'active',
        ]);
    }

    private function seedOriginal(): void
    {
        app()->call([app(AssistantBrowserDemoSeeder::class), 'run']);
    }

    private function seedExpanded(): void
    {
        app()->call([app(AssistantExpandedDemoSeeder::class), 'run']);
    }
}
