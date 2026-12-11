<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductInventoryRevision;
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
