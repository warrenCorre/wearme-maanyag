<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductInventoryRevision;
use App\Models\SalesTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InputBoundsAndRevisionActorTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_numbers_beyond_what_the_database_holds_get_a_validation_message(): void
    {
        [$owner, $product] = $this->setUpProduct();

        $this->actingAs($owner)->from(route('products.edit', $product))->put(route('products.update', $product), [
            'product_code' => $product->product_code, 'product_name' => $product->product_name,
            'category_id' => $product->category_id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => '1000000000000', 'low_stock_threshold' => '999999999',
        ])->assertSessionHasErrors(['price', 'low_stock_threshold']);

        $this->actingAs($owner)->from(route('products.edit', $product))->put(route('products.update', $product), [
            'product_code' => $product->product_code, 'product_name' => $product->product_name,
            'category_id' => $product->category_id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => '12.345', 'low_stock_threshold' => '1',
        ])->assertSessionHasErrors('price');

        $this->assertSame('150.00', $product->fresh()->price);
    }

    public function test_a_description_longer_than_the_limit_gets_a_validation_message(): void
    {
        [$owner, $product] = $this->setUpProduct();
        $form = [
            'product_code' => $product->product_code, 'product_name' => $product->product_name, 'category_id' => $product->category_id,
            'collection_date' => '2026-12-01', 'price' => '150.00', 'low_stock_threshold' => '1',
        ];

        $this->actingAs($owner)->put(route('products.update', $product), [...$form, 'description' => str_repeat('a', 2001)])->assertSessionHasErrors('description');
        $this->put(route('products.update', $product), [...$form, 'description' => str_repeat('a', 2000)])->assertSessionHasNoErrors();

        $this->assertSame(2000, mb_strlen($product->fresh()->description));
    }

    public function test_a_sale_total_beyond_what_the_database_holds_is_refused_and_changes_nothing(): void
    {
        [$owner, $product] = $this->setUpProduct();
        $product->update(['price' => '50000000.00']);
        $rows = [['product_id' => $product->id, 'quantity' => 2]];
        $buyer = ['sale_type' => 'walk_in', 'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000001'];

        $this->actingAs($owner)->post(route('sales.store'), ['sale_type' => 'walk_in', 'payment_status' => 'paid', 'items' => $rows])->assertSessionHasErrors('items');
        $this->post(route('unpaid.store'), [...$buyer, 'products' => $rows, 'amount_paid' => '0'])->assertSessionHasErrors('products');
        $this->assertDatabaseCount('tbl_sales_transactions', 0);
        $this->assertSame(2, $product->fresh()->quantity);

        $this->post(route('unpaid.store'), [...$buyer, 'products' => [['product_id' => $product->id, 'quantity' => 1]], 'amount_paid' => '0'])->assertSessionHasNoErrors();
        $sale = SalesTransaction::query()->sole();
        $this->patch(route('unpaid.transaction.update', $sale), [
            ...$buyer, 'products' => [['product_id' => $product->id, 'quantity' => 1]], 'amount_paid' => '0',
        ])->assertSessionHasErrors('products');

        $this->assertSame('50000000.00', $sale->fresh()->total_amount);
        $this->assertSame(1, $product->fresh()->quantity);
    }

    public function test_each_product_revision_records_who_made_the_change(): void
    {
        [$owner, $product] = $this->setUpProduct();

        $this->actingAs($owner)->put(route('products.update', $product), [
            'product_code' => $product->product_code, 'product_name' => $product->product_name,
            'category_id' => $product->category_id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => '120.00', 'low_stock_threshold' => '1',
        ])->assertSessionHasNoErrors();

        $revision = ProductInventoryRevision::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame('120.00', $revision->price);
        $this->assertSame($owner->id, $revision->changed_by);
    }

    /** @return array{0: User, 1: Product} */
    private function setUpProduct(): array
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test',
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Fictional Tops', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'FIC-TEE', 'product_name' => 'Fictional Tee', 'category_id' => $category->id,
            'description' => 'Fictional item', 'collection_date' => '2026-12-01', 'price' => '150.00',
            'quantity' => 2, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        return [$owner, $product];
    }
}
