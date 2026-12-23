<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickPickTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Manila'));
        $this->owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $this->cashier = $this->makeUser('cashier', 'Synthetic Cashier');
    }

    private function makeUser(string $role, string $name): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => str($name)->slug().'@example.test',
            'password' => 'synthetic-password',
            'phone' => '09'.random_int(100000000, 999999999),
            'address' => 'Synthetic address',
            'role' => $role,
            'profile_image' => 'default-profile.png',
            'status' => 'active',
        ]);
    }

    private function makeProduct(string $name, int $quantity = 5): Product
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Tops'], ['status' => 'active']);

        return Product::query()->create([
            'product_code' => 'Q-'.strtoupper(substr(md5($name), 0, 5)),
            'product_name' => $name,
            'category_id' => $category->id,
            'description' => 'Synthetic.',
            'collection_date' => '2026-11-05',
            'price' => 100,
            'quantity' => $quantity,
            'low_stock_threshold' => 2,
            'image' => 'products/x.jpg',
            'status' => 'active',
            'created_by' => $this->owner->id,
            'updated_by' => $this->owner->id,
        ]);
    }

    private function sell(User $by, Product $product, int $units, string $date = '2026-12-10', string $status = 'paid'): void
    {
        $sale = SalesTransaction::query()->create([
            'transaction_no' => 'Q-'.uniqid(),
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'total_amount' => 100 * $units,
            'payment_status' => $status,
            'recorded_by' => $by->id,
            'transaction_date' => $date.' 04:00:00',
        ]);
        SalesTransactionItem::query()->create([
            'transaction_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $units,
            'unit_price' => 100,
            'subtotal' => 100 * $units,
        ]);
    }

    /** @return list<string> */
    private function picksFor(User $user): array
    {
        return $this->actingAs($user)->get(route('sales.create'))->assertOk()->viewData('picks')->pluck('product_name')->all();
    }

    public function test_owner_gets_the_best_sellers_that_can_still_be_sold(): void
    {
        $this->sell($this->owner, $this->makeProduct('Second'), 3);
        $this->sell($this->cashier, $this->makeProduct('First'), 5);
        $this->sell($this->owner, $this->makeProduct('Third'), 2);
        $this->sell($this->owner, $this->makeProduct('Fourth'), 1);
        $this->sell($this->owner, $this->makeProduct('Sold out', 0), 9);
        $this->sell($this->owner, $this->makeProduct('Cancelled'), 9, status: 'cancelled');
        $this->sell($this->owner, $this->makeProduct('Long ago'), 9, '2026-08-01');

        $this->assertSame(['First', 'Second', 'Third'], $this->picksFor($this->owner));
        $this->get(route('sales.create'))->assertSee('Best sellers')->assertSee('aria-label="Add one First"', false);
    }

    public function test_cashier_only_gets_what_they_sold_themselves(): void
    {
        $this->sell($this->owner, $this->makeProduct('Store favourite'), 9);
        $this->assertSame([], $this->picksFor($this->cashier));
        $this->get(route('sales.create'))->assertDontSee('You often sell');

        $this->sell($this->cashier, $this->makeProduct('Own item'), 1);
        $this->assertSame(['Own item'], $this->picksFor($this->cashier));
        $this->get(route('sales.create'))->assertSee('You often sell')->assertDontSee('Best sellers');
    }

    public function test_forms_show_a_preview_and_the_cashier_form_lists_its_limits(): void
    {
        $product = $this->makeProduct('Previewed product');

        $this->actingAs($this->owner)->get(route('products.create'))->assertOk()->assertSee('data-product-preview', false);
        $this->get(route('products.edit', $product))->assertOk()->assertSee('data-product-preview', false);
        $this->get(route('cashiers.create'))->assertOk()
            ->assertSee('data-cashier-preview', false)
            ->assertSee('What a Cashier can do')
            ->assertSee('Refund or cancel a sale');
    }

    /** The access list on the Cashier form must stay true. */
    public function test_cashiers_are_kept_out_of_what_the_form_says_is_owner_only(): void
    {
        $this->actingAs($this->cashier);

        foreach (['dashboard', 'reports.index', 'sales', 'products.index', 'cashiers.index', 'assistant.index'] as $ownerOnly) {
            $this->get(route($ownerOnly))->assertForbidden();
        }

        foreach (['sales.create', 'unpaid.create', 'unpaid.index', 'receipts.index', 'profile.edit'] as $allowed) {
            $this->get(route($allowed))->assertOk();
        }
    }
}
