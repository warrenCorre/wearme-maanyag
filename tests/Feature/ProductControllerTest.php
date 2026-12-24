<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_recorded_and_unknown_collection_dates_in_the_product_list(): void
    {
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-001',
            'product_name' => 'Synthetic Pants',
            'category_id' => $category->id,
            'description' => 'Synthetic product.',
            'collection_date' => '2026-10-15',
            'price' => 100,
            'quantity' => 2,
            'low_stock_threshold' => 1,
            'image' => 'products/synthetic.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        $legacyProduct = $product->replicate();
        $legacyProduct->product_code = 'SYN-002';
        $legacyProduct->collection_date = null;
        $legacyProduct->save();

        $response = $this->actingAs($owner)->get(route('products.index'));

        $response->assertSee('Collection date');
        $response->assertSee('Oct 15, 2026');
        $response->assertSee('Not recorded');
    }

    /**
     * @return array<string, Product>
     */
    private function seedFilterableProducts(User $owner): array
    {
        $category = Category::query()->create(['category_name' => 'Outerwear', 'status' => 'active']);
        $tops = Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);
        $make = fn (string $code, string $name, Category $cat, int $qty, ?string $date) => Product::query()->create([
            'product_code' => $code,
            'product_name' => $name,
            'category_id' => $cat->id,
            'description' => 'Synthetic.',
            'collection_date' => $date,
            'price' => 100,
            'quantity' => $qty,
            'low_stock_threshold' => 5,
            'image' => 'products/x.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        return [
            'jacket' => $make('F-001', 'Denim Jacket', $category, 20, '2026-08-25'),
            'tee' => $make('F-002', 'Graphic Tee', $tops, 3, '2026-09-01'),
            'belt' => $make('F-003', 'Leather Belt', $tops, 0, '2026-09-01'),
            'coat' => $make('F-004', '100% Wool_Coat', $category, 9, '2026-10-05'),
        ];
    }

    public function test_status_filters_split_available_low_stock_and_out_of_stock(): void
    {
        $owner = $this->createOwner();
        $this->seedFilterableProducts($owner);

        $this->actingAs($owner)->get(route('products.index', ['status' => 'available']))
            ->assertSee('Denim Jacket')->assertSee('100% Wool_Coat')
            ->assertDontSee('Graphic Tee')->assertDontSee('Leather Belt');
        $this->actingAs($owner)->get(route('products.index', ['status' => 'low_stock']))
            ->assertSee('Graphic Tee')->assertDontSee('Leather Belt')->assertDontSee('Denim Jacket');
        $this->actingAs($owner)->get(route('products.index', ['status' => 'out_of_stock']))
            ->assertSee('Leather Belt')->assertSee('Out of stock')->assertDontSee('Graphic Tee');

        // The Dashboard's restocking list opens both kinds together.
        $this->actingAs($owner)->get(route('products.index', ['status' => 'needs_restock']))
            ->assertSee('Leather Belt')->assertSee('Graphic Tee')->assertDontSee('Denim Jacket');
    }

    public function test_search_matches_name_code_and_category_and_treats_wildcards_literally(): void
    {
        $owner = $this->createOwner();
        $this->seedFilterableProducts($owner);

        $this->actingAs($owner)->get(route('products.index', ['q' => 'Tops']))
            ->assertSee('Graphic Tee')->assertSee('Leather Belt')->assertDontSee('Denim Jacket');
        $this->actingAs($owner)->get(route('products.index', ['q' => 'F-001']))
            ->assertSee('Denim Jacket')->assertDontSee('Graphic Tee');
        $this->actingAs($owner)->get(route('products.index', ['q' => '%']))
            ->assertSee('100% Wool_Coat')->assertDontSee('Denim Jacket');
        $this->actingAs($owner)->get(route('products.index', ['q' => 'ool_C']))
            ->assertSee('100% Wool_Coat');
    }

    public function test_collection_date_range_filters_and_labels_each_collection_in_order(): void
    {
        $owner = $this->createOwner();
        $this->seedFilterableProducts($owner);

        $this->actingAs($owner)->get(route('products.index', ['range' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30']))
            ->assertSee('Graphic Tee')->assertSee('Leather Belt')
            ->assertDontSee('Denim Jacket')->assertDontSee('100% Wool_Coat');

        $all = $this->actingAs($owner)->get(route('products.index'));
        $all->assertSeeInOrder(['Aug 25, 2026', '1st Collection']);
        $all->assertSee('2nd Collection');
        $all->assertSee('3rd Collection');
    }

    public function test_invalid_filters_fall_back_to_unfiltered_results_with_a_message(): void
    {
        $owner = $this->createOwner();
        $this->seedFilterableProducts($owner);

        $this->actingAs($owner)->get(route('products.index', ['status' => 'bogus']))
            ->assertSee('Showing unfiltered results')->assertSee('Denim Jacket')->assertSee('Leather Belt');
        $this->actingAs($owner)->get(route('products.index', ['range' => 'custom', 'from' => '2026-09-30', 'to' => '2026-09-01']))
            ->assertSee('Showing unfiltered results')->assertSee('Denim Jacket');
    }

    public function test_summary_cards_ignore_filters_and_the_list_is_paginated(): void
    {
        $owner = $this->createOwner();
        $products = $this->seedFilterableProducts($owner);
        foreach (range(1, 14) as $i) {
            $copy = $products['jacket']->replicate();
            $copy->product_code = 'P-'.$i;
            $copy->product_name = 'Bulk Item '.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $copy->save();
        }

        $response = $this->actingAs($owner)->get(route('products.index', ['status' => 'out_of_stock']));
        $response->assertViewHas('availableCount', 16)->assertViewHas('lowStockCount', 2)->assertViewHas('outOfStockCount', 1);

        $page = $this->actingAs($owner)->get(route('products.index'));
        $this->assertSame(15, $page->viewData('products')->count());
        $this->assertSame(18, $page->viewData('products')->total());
    }

    public function test_owner_sees_the_collection_date_field_on_the_product_form(): void
    {
        $owner = $this->createOwner();

        $response = $this->actingAs($owner)->get(route('products.create'));

        $response->assertSee('Collection date');
        $response->assertSee('name="collection_date"', false);
    }

    public function test_owner_creates_a_product_with_its_collection_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00'));
        Storage::fake('public');
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);

        $response = $this->actingAs($owner)->post(route('products.store'), $this->productPayload($category, '2026-10-15'));

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('tbl_products', [
            'product_code' => 'SYN-001',
        ]);
        $this->assertSame('2026-10-15', Product::query()->firstOrFail()->collection_date->toDateString());
        $this->assertDatabaseHas('tbl_store_activity_events', [
            'event_type' => 'product_created', 'subject_type' => 'product',
            'subject_id' => Product::query()->firstOrFail()->id, 'actor_id' => $owner->id,
        ]);
    }

    public function test_owner_can_save_and_add_another_item_from_the_same_collection(): void
    {
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00'));
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $payload = [...$this->productPayload($category, '2026-10-15'), 'add_another' => '1'];

        $this->actingAs($this->createOwner())->followingRedirects()->post(route('products.store'), $payload)
            ->assertOk()
            ->assertSee($payload['product_name'].' was added as SYN-001. You can add the next one now.')
            ->assertSee('value="2026-10-15"', false)
            ->assertSee('value="'.$category->id.'" selected', false)
            ->assertDontSee('value="'.$payload['product_code'].'"', false);

        $this->assertDatabaseHas('tbl_products', ['product_code' => $payload['product_code']]);
    }

    public function test_owner_cannot_create_a_product_without_a_collection_date(): void
    {
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $payload = $this->productPayload($category, '2026-10-15');
        unset($payload['collection_date']);

        $response = $this->actingAs($owner)->post(route('products.store'), $payload);

        $response->assertSessionHasErrors('collection_date');
        $this->assertDatabaseCount('tbl_products', 0);
    }

    public function test_owner_cannot_create_a_product_with_a_future_collection_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00'));
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);

        $response = $this->actingAs($owner)->post(route('products.store'), $this->productPayload($category, '2026-11-06'));

        $response->assertSessionHasErrors('collection_date');
        $this->assertDatabaseCount('tbl_products', 0);
    }

    public function test_owner_cannot_create_a_product_with_an_invalid_collection_date(): void
    {
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);

        $response = $this->actingAs($owner)->post(route('products.store'), $this->productPayload($category, 'not-a-date'));

        $response->assertSessionHasErrors('collection_date');
        $this->assertDatabaseCount('tbl_products', 0);
    }

    public function test_owner_records_a_real_date_when_editing_a_legacy_product(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00'));
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-001',
            'product_name' => 'Synthetic Pants',
            'category_id' => $category->id,
            'description' => 'Synthetic product.',
            'collection_date' => null,
            'price' => 100,
            'quantity' => 2,
            'low_stock_threshold' => 1,
            'image' => 'products/legacy.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        $payload = $this->productPayload($category, '2026-10-15');
        unset($payload['image']);
        unset($payload['quantity']);

        $response = $this->actingAs($owner)->put(route('products.update', $product), $payload);

        $response->assertRedirect(route('products.index'));
        $this->assertSame('2026-10-15', $product->fresh()->collection_date->toDateString());
        $this->assertDatabaseHas('tbl_store_activity_events', [
            'event_type' => 'product_updated', 'subject_id' => $product->id, 'actor_id' => $owner->id,
        ]);
    }

    public function test_owner_cannot_change_stock_through_the_product_edit_form(): void
    {
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-001',
            'product_name' => 'Synthetic Pants',
            'category_id' => $category->id,
            'description' => 'Synthetic product.',
            'collection_date' => '2026-10-15',
            'price' => 100,
            'quantity' => 5,
            'low_stock_threshold' => 1,
            'image' => 'products/synthetic.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->get(route('products.edit', $product))
            ->assertSee('Adjust Stock')
            ->assertDontSee('name="quantity"', false);

        $payload = $this->productPayload($category, '2026-10-15');
        unset($payload['image']);
        $payload['quantity'] = 10;

        $this->actingAs($owner)
            ->put(route('products.update', $product), $payload)
            ->assertSessionHasErrors('quantity');

        $this->assertSame(5, $product->fresh()->quantity);
        $this->assertDatabaseCount('tbl_inventory_adjustments', 0);
        $this->assertDatabaseCount('tbl_store_activity_events', 0);

        $payload['quantity'] = '';
        $this->actingAs($owner)
            ->put(route('products.update', $product), $payload)
            ->assertRedirect(route('products.index'));

        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_owner_cannot_permanently_delete_a_product_referenced_by_an_unpaid_sale_item(): void
    {
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-HISTORY', 'product_name' => 'Synthetic Jacket',
            'category_id' => $category->id, 'description' => 'Synthetic product',
            'collection_date' => '2026-11-05', 'price' => '10.00', 'quantity' => 2,
            'low_stock_threshold' => 1, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        $sale = SalesTransaction::query()->create([
            'transaction_no' => 'SYN-UNPAID-HISTORY', 'sale_type' => 'walk_in',
            'online_platform' => 'N/A', 'customer_name' => 'Synthetic Customer',
            'total_amount' => '10.00', 'payment_status' => 'unpaid',
            'recorded_by' => $owner->id, 'transaction_date' => '2026-11-05 10:00:00',
        ]);
        $sale->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => '10.00', 'subtotal' => '10.00']);
        $sale->unpaidPayment()->create(['amount_paid' => '0.00', 'balance' => '10.00', 'status' => 'pending', 'updated_by' => $owner->id]);
        $product->update(['status' => 'archived']);
        $product->delete();

        $this->actingAs($owner)->delete(route('products.permanent', $product->id))->assertSessionHasErrors('product');

        $this->assertDatabaseHas('tbl_products', ['id' => $product->id, 'status' => 'archived']);
        $this->assertDatabaseCount('tbl_sales_transaction_items', 1);
        $this->assertDatabaseCount('tbl_unpaid_payments', 1);
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_archive_restore_and_permanent_removal_leave_anonymous_activity(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00'));
        Storage::fake('public');
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $this->actingAs($owner)->post(route('products.store'), $this->productPayload($category, '2026-10-15'))
            ->assertRedirect(route('products.index'));
        $product = Product::query()->firstOrFail();

        $this->actingAs($owner)->patch(route('products.archive', $product))->assertRedirect(route('products.index'));
        $this->actingAs($owner)->patch(route('products.restore', $product->id))->assertRedirect(route('products.archive.index'));
        $this->actingAs($owner)->patch(route('products.archive', $product))->assertRedirect(route('products.index'));
        $this->actingAs($owner)->delete(route('products.permanent', $product->id))->assertRedirect(route('products.archive.index'));

        $this->assertDatabaseMissing('tbl_products', ['id' => $product->id]);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'product_archived', 'subject_id' => $product->id]);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'product_restored', 'subject_id' => $product->id]);
        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'product_deleted', 'subject_id' => $product->id]);
        $this->assertDatabaseCount('tbl_store_activity_events', 5);
    }

    public function test_archive_displays_philippine_time_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 16:30:00', 'UTC'));
        $owner = $this->createOwner();
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-ARCHIVE', 'product_name' => 'Synthetic Jacket',
            'category_id' => $category->id, 'description' => 'Synthetic product',
            'collection_date' => '2026-11-05', 'price' => '10.00', 'quantity' => 2,
            'low_stock_threshold' => 1, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner)->patch(route('products.archive', $product))
            ->assertRedirect(route('products.index'));

        $this->actingAs($owner)->get(route('products.archive.index'))
            ->assertOk()->assertSee('Dec 03, 2026 12:30 AM');
    }

    public function test_photos_use_the_public_disk_address_on_this_computer_and_in_a_cloud_bucket(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['profile_image' => 'profile-photos/owner.webp'])->save();
        $category = Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-PHOTO',
            'product_name' => 'Synthetic Top',
            'description' => 'Synthetic product.',
            'category_id' => $category->id,
            'price' => 100,
            'quantity' => 2,
            'low_stock_threshold' => 1,
            'image' => 'products/top.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->assertSame('/storage/products/top.jpg', $product->imageUrl());
        $this->assertSame('/storage/profile-photos/owner.webp', $owner->photoUrl());

        config(['filesystems.disks.public' => [
            'driver' => 's3',
            'key' => 'fake-key',
            'secret' => 'fake-secret',
            'bucket' => 'wearme-photos',
            'url' => 'https://photos.example.test',
            'endpoint' => 'https://bucket.example.test',
            'region' => 'auto',
        ]]);
        Storage::forgetDisk('public');

        $this->assertSame('https://photos.example.test/products/top.jpg', $product->imageUrl());
        $this->actingAs($owner)->get(route('products.index'))->assertOk()
            ->assertSee('src="https://photos.example.test/products/top.jpg"', false)
            ->assertSee('https://photos.example.test/profile-photos/owner.webp', false);

        $this->assertNull($product->replicate()->fill(['image' => ''])->imageUrl());
    }

    public function test_the_add_form_fills_in_the_next_code_and_the_edit_form_keeps_its_own(): void
    {
        Storage::fake('public');
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $this->actingAs($this->createOwner());
        $this->get(route('products.create'))->assertOk()->assertSee('name="product_code" value="WM-0001"', false);

        foreach (['WM-0011', 'WM-DEMO', 'WM-12', 'OTHER-9999'] as $code) {
            $this->post(route('products.store'), $this->automaticPayload($category, $code, 'Item '.$code))->assertSessionHasNoErrors();
        }
        Product::query()->where('product_code', 'WM-0011')->firstOrFail()->delete();

        $this->assertSame('WM-0012', Product::nextCode());
        $this->get(route('products.create'))->assertSee('name="product_code" value="WM-0012"', false)->assertSee('Filled in for you');
        $this->get(route('products.edit', Product::query()->where('product_code', 'OTHER-9999')->firstOrFail()))
            ->assertSee('value="OTHER-9999"', false)->assertDontSee('suggested_code')->assertDontSee('Filled in for you');
    }

    public function test_an_automatic_code_that_was_just_taken_moves_to_the_next_free_one(): void
    {
        Storage::fake('public');
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $this->actingAs($this->createOwner());

        $this->post(route('products.store'), $this->automaticPayload($category, 'WM-0001', 'Blue Jeans'))
            ->assertSessionHas('status', 'Blue Jeans was added as WM-0001.');
        $this->post(route('products.store'), $this->automaticPayload($category, 'WM-0001', 'Red Skirt'))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Red Skirt was added as WM-0002.');

        $this->assertSame(['WM-0001' => 'Blue Jeans', 'WM-0002' => 'Red Skirt'], Product::query()->pluck('product_name', 'product_code')->all());
    }

    public function test_sending_the_same_form_twice_adds_the_product_once(): void
    {
        Storage::fake('public');
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $this->actingAs($this->createOwner());

        $this->post(route('products.store'), $this->automaticPayload($category, 'WM-0001', 'Blue Jeans'))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->automaticPayload($category, 'WM-0001', 'Blue Jeans'))
            ->assertSessionHasErrors(['product_code' => 'Blue Jeans was already added as WM-0001. To add another one like it, type a different code.']);

        $this->assertSame(1, Product::query()->count());
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
        $this->assertCount(1, Storage::disk('public')->allFiles('products'));
    }

    public function test_a_code_typed_by_hand_is_kept_and_is_never_changed_when_taken(): void
    {
        Storage::fake('public');
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $this->actingAs($this->createOwner());
        $typed = [...$this->automaticPayload($category, 'WM-0001', 'Blue Jeans'), 'product_code' => 'MY-CODE'];

        $this->post(route('products.store'), $typed)->assertSessionHas('status', 'Blue Jeans was added as MY-CODE.');
        $this->post(route('products.store'), [...$typed, 'product_name' => 'Red Skirt', 'image' => UploadedFile::fake()->image('other.jpg')])->assertSessionHasErrors('product_code');

        $this->assertSame(1, Product::query()->count());
    }

    /** @return array<string, mixed> What the form sends when its filled-in code was left as it is. */
    private function automaticPayload(Category $category, string $code, string $name): array
    {
        return [...$this->productPayload($category, '2026-01-15'), 'product_code' => $code, 'suggested_code' => $code, 'product_name' => $name];
    }

    private function createOwner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'owner@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => '',
            'status' => 'active',
        ]);
    }

    private function productPayload(Category $category, string $collectionDate): array
    {
        return [
            'product_code' => 'SYN-001',
            'product_name' => 'Synthetic Pants',
            'category_id' => $category->id,
            'description' => 'Synthetic product.',
            'collection_date' => $collectionDate,
            'price' => '100.00',
            'quantity' => 2,
            'low_stock_threshold' => 1,
            'image' => UploadedFile::fake()->image('product.jpg'),
        ];
    }
}
