<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SalesTransactionStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_paid_sale_deducts_stock_and_prices_items_from_the_database(): void
    {
        [$cashier, $tee, $belt] = $this->setUpStore();

        $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([
            ['product_id' => $tee->id, 'quantity' => 2, 'unit_price' => '1.00'],
            ['product_id' => $belt->id, 'quantity' => 1],
        ]) + ['total_amount' => '1.00'])->assertSessionHasNoErrors();

        $sale = SalesTransaction::query()->sole();
        $this->assertSame('420.00', $sale->total_amount);
        $this->assertSame('paid', $sale->payment_status);
        $this->assertSame(3, $tee->fresh()->quantity);
        $this->assertSame(0, $belt->fresh()->quantity);
        $this->assertDatabaseHas('tbl_sales_transaction_items', ['product_id' => $tee->id, 'unit_price' => '150.00', 'subtotal' => '300.00']);
    }

    public function test_a_cashier_cannot_sell_more_than_the_stock_on_hand(): void
    {
        [$cashier, $tee] = $this->setUpStore();

        $this->actingAs($cashier)->from(route('sales.create'))
            ->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 6]]))
            ->assertSessionHasErrors('items.0.quantity');

        $this->assertDatabaseCount('tbl_sales_transactions', 0);
        $this->assertSame(5, $tee->fresh()->quantity);
    }

    public function test_an_archived_product_cannot_be_sold(): void
    {
        [$cashier, $tee] = $this->setUpStore();
        $tee->update(['status' => 'archived']);
        $tee->delete();

        $this->actingAs($cashier)->from(route('sales.create'))
            ->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 1]]))
            ->assertSessionHasErrors('items.0.product_id');

        $this->assertDatabaseCount('tbl_sales_transactions', 0);
    }

    public function test_the_same_product_cannot_appear_twice_in_one_sale(): void
    {
        [$cashier, $tee] = $this->setUpStore();

        $this->actingAs($cashier)->from(route('sales.create'))
            ->post(route('sales.store'), $this->walkIn([
                ['product_id' => $tee->id, 'quantity' => 1],
                ['product_id' => $tee->id, 'quantity' => 1],
            ]))
            ->assertSessionHasErrors('items');

        $this->assertSame(5, $tee->fresh()->quantity);
    }

    public function test_a_failure_while_saving_items_rolls_back_the_whole_sale(): void
    {
        [$cashier, $tee, $belt] = $this->setUpStore();
        SalesTransactionItem::creating(function (SalesTransactionItem $item) use ($belt): void {
            if ($item->product_id === $belt->id) {
                throw new RuntimeException('Simulated failure while saving an item.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([
                ['product_id' => $tee->id, 'quantity' => 1],
                ['product_id' => $belt->id, 'quantity' => 1],
            ]));
            $this->fail('The simulated failure should have stopped the sale.');
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseCount('tbl_sales_transactions', 0);
        $this->assertDatabaseCount('tbl_sales_transaction_items', 0);
        $this->assertSame(5, $tee->fresh()->quantity);
        $this->assertSame(1, $belt->fresh()->quantity);
    }

    public function test_online_sales_need_customer_details_and_walk_in_sales_stay_anonymous(): void
    {
        [$cashier, $tee] = $this->setUpStore();
        $online = ['sale_type' => 'online', 'online_platform' => 'TikTok', 'payment_status' => 'paid', 'items' => [['product_id' => $tee->id, 'quantity' => 1]]];

        $this->actingAs($cashier)->from(route('sales.create'))->post(route('sales.store'), $online)
            ->assertSessionHasErrors(['customer_name', 'customer_contact', 'delivery_address']);
        $this->assertDatabaseCount('tbl_sales_transactions', 0);

        $this->actingAs($cashier)->post(route('sales.store'), $online + [
            'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000002', 'delivery_address' => 'Fictional street',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tbl_sales_transactions', [
            'sale_type' => 'online', 'customer_name' => 'Fictional Buyer',
            'customer_contact' => '0000000002', 'delivery_address' => 'Fictional street',
        ]);

        $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 1]]) + [
            'customer_name' => 'Should Be Ignored',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tbl_sales_transactions', ['sale_type' => 'walk_in', 'customer_name' => null]);
    }

    public function test_online_sales_are_offered_only_through_facebook_and_tiktok(): void
    {
        [$cashier, $tee] = $this->setUpStore();

        $this->actingAs($cashier)->from(route('sales.create'))->post(route('sales.store'), [
            'sale_type' => 'online', 'online_platform' => 'Messenger', 'payment_status' => 'paid',
            'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000002', 'delivery_address' => 'Fictional street',
            'items' => [['product_id' => $tee->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('online_platform');
        $this->assertDatabaseCount('tbl_sales_transactions', 0);

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertSeeInOrder(['value="Facebook"', 'value="TikTok"'], false)
            ->assertDontSee('Messenger');
    }

    public function test_cashier_lands_on_the_recording_page_and_gets_receipt_actions_after_recording(): void
    {
        [$cashier, $tee] = $this->setUpStore();

        $this->post(route('login.authenticate'), ['email' => $cashier->email, 'password' => 'synthetic-password-123'])
            ->assertRedirect(route('sales.create'));

        $response = $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 1]]));
        $sale = SalesTransaction::query()->sole();
        $response->assertRedirect(route('sales.create'));

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertOk()
            ->assertSee($sale->transaction_no)
            ->assertSee(route('receipts.index', $sale), false)
            ->assertSee(route('receipts.download', $sale), false)
            ->assertDontSee('Back to sales');

        $this->actingAs($cashier)->get(route('sales'))->assertForbidden();
    }

    public function test_owner_stays_on_the_recording_page_with_receipt_actions_and_keeps_the_sales_list(): void
    {
        [$cashier, $tee] = $this->setUpStore();
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $this->actingAs($owner)->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 1]]))
            ->assertRedirect(route('sales.create'));
        $sale = SalesTransaction::query()->sole();

        $this->actingAs($owner)->get(route('sales.create'))
            ->assertOk()
            ->assertSee($sale->transaction_no)
            ->assertSee(route('receipts.index', $sale), false)
            ->assertSee(route('receipts.download', $sale), false)
            ->assertSee('Back to sales');

        $this->actingAs($owner)->get(route('sales'))->assertOk()->assertSee(route('receipts.index'), false);
        $this->actingAs($owner)->get(route('receipts.index', $sale))->assertOk()->assertSee($sale->transaction_no);
    }

    public function test_the_recording_page_lists_every_sellable_product_with_price_stock_and_quantity_controls(): void
    {
        [$cashier, $tee, $belt] = $this->setUpStore();
        $belt->update(['quantity' => 0]);

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertOk()
            ->assertSeeInOrder(['Walk-in sales', 'Online sales', 'Select products', 'Transaction summary', 'Record sale', 'After recording'])
            ->assertSee('Fictional Tee')
            ->assertSee('₱150.00')
            ->assertSee('name="items['.$tee->id.'][quantity]"', false)
            ->assertSee('max="5"', false)
            ->assertSee('Add one Fictional Tee')
            ->assertDontSee('Fictional Belt')
            ->assertSee('Available once the sale is recorded.');
    }

    public function test_items_keyed_by_product_from_the_table_are_recorded(): void
    {
        [$cashier, $tee, $belt] = $this->setUpStore();

        $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([
            $belt->id => ['product_id' => $belt->id, 'quantity' => 1],
            $tee->id => ['product_id' => $tee->id, 'quantity' => 2],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('sales.create'));

        $this->assertSame('420.00', SalesTransaction::query()->sole()->total_amount);
        $this->assertSame(3, $tee->fresh()->quantity);
        $this->assertSame(0, $belt->fresh()->quantity);
    }

    public function test_a_stock_error_is_shown_and_the_chosen_quantity_is_kept(): void
    {
        [$cashier, $tee] = $this->setUpStore();

        $this->actingAs($cashier)->from(route('sales.create'))
            ->post(route('sales.store'), $this->walkIn([$tee->id => ['product_id' => $tee->id, 'quantity' => 6]]))
            ->assertRedirect(route('sales.create'));

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertSee('Not enough stock for Fictional Tee. Available quantity: 5.')
            ->assertSee('value="6" data-quantity-input', false);
    }

    public function test_receipts_say_they_are_not_an_invoice(): void
    {
        [$cashier, $tee] = $this->setUpStore();
        $this->actingAs($cashier)->post(route('sales.store'), $this->walkIn([['product_id' => $tee->id, 'quantity' => 1]]));
        $sale = SalesTransaction::query()->sole();

        $this->actingAs($cashier)->get(route('receipts.download', $sale))
            ->assertOk()
            ->assertSee('Sales Record')
            ->assertDontSee('Official Sales Receipt')
            ->assertSee('This is not an invoice and is not valid for claiming input tax.');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function walkIn(array $items): array
    {
        return ['sale_type' => 'walk_in', 'payment_status' => 'paid', 'items' => $items];
    }

    /** @return array{0: User, 1: Product, 2: Product} */
    private function setUpStore(): array
    {
        $owner = $this->createUser('store_owner', 'store-owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $category = Category::query()->create(['category_name' => 'Fictional Tops', 'status' => 'active']);

        $tee = $this->createProduct($owner, $category, 'FIC-TEE', 'Fictional Tee', '150.00', 5);
        $belt = $this->createProduct($owner, $category, 'FIC-BELT', 'Fictional Belt', '120.00', 1);

        return [$cashier, $tee, $belt];
    }

    private function createProduct(User $owner, Category $category, string $code, string $name, string $price, int $quantity): Product
    {
        return Product::query()->create([
            'product_code' => $code, 'product_name' => $name, 'category_id' => $category->id,
            'description' => 'Fictional item', 'collection_date' => '2026-12-01', 'price' => $price,
            'quantity' => $quantity, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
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
