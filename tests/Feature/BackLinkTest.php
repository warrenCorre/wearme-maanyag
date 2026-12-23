<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BackLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $this->cashier = $this->makeUser('cashier', 'Synthetic Cashier');
        $category = Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);
        $this->product = Product::query()->create([
            'product_code' => 'BACK-1',
            'product_name' => 'Synthetic top',
            'category_id' => $category->id,
            'description' => 'Synthetic.',
            'collection_date' => '2026-11-05',
            'price' => 100,
            'quantity' => 5,
            'low_stock_threshold' => 2,
            'image' => 'products/x.jpg',
            'status' => 'active',
            'created_by' => $this->owner->id,
            'updated_by' => $this->owner->id,
        ]);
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

    /** The address used for a route in these tests, with the one record it needs. */
    private function address(string $name): string
    {
        return match (true) {
            in_array($name, ['products.edit', 'products.adjustments.create'], true) => route($name, $this->product),
            in_array($name, ['cashiers.show', 'cashiers.edit'], true) => route($name, $this->cashier),
            default => route($name),
        };
    }

    #[TestWith(['categories.index', 'products.create', 'Back to add product'])]
    #[TestWith(['categories.index', 'products.edit', 'Back to edit product'])]
    #[TestWith(['products.adjustments.create', 'products.index', 'Back to products'])]
    #[TestWith(['products.adjustments.create', 'products.edit', 'Back to edit product'])]
    #[TestWith(['products.adjustments.create', 'dashboard', 'Back to dashboard'])]
    #[TestWith(['cashiers.edit', 'cashiers.show', 'Back to cashier'])]
    #[TestWith(['receipts.index', 'sales.create', 'Back to sales'])]
    public function test_back_returns_to_the_page_the_owner_came_from(string $page, string $from, string $label): void
    {
        $this->actingAs($this->owner)->from($this->address($from))->get($this->address($page))
            ->assertOk()
            ->assertViewHas('back', ['url' => $this->address($from), 'label' => $label])
            ->assertSee('aria-label="'.$label.'"', false);
    }

    #[TestWith(['categories.index', 'products.create'])]
    #[TestWith(['products.adjustments.create', 'products.index'])]
    #[TestWith(['cashiers.edit', 'cashiers.index'])]
    #[TestWith(['receipts.index', 'sales'])]
    public function test_back_uses_the_usual_page_when_the_visit_came_from_elsewhere(string $page, string $usual): void
    {
        foreach (['https://elsewhere.example/products/create', route('profile.show')] as $elsewhere) {
            $this->actingAs($this->owner)->from($elsewhere)->get($this->address($page))
                ->assertOk()
                ->assertViewHas('back', fn (array $back): bool => $back['url'] === route($usual));
        }
    }

    public function test_back_still_returns_to_the_product_form_after_saving_a_category(): void
    {
        $edit = route('products.edit', $this->product);
        $this->actingAs($this->owner)->from($edit)->get(route('categories.index'))->assertOk();

        $this->from(route('categories.index'))->post(route('categories.store'), ['category_name' => 'Dresses'])->assertRedirect(route('categories.index'));
        $this->get(route('categories.index'))->assertViewHas('back', fn (array $back): bool => $back['url'] === $edit);

        $this->from(route('products.create'))->get(route('categories.index'))
            ->assertViewHas('back', fn (array $back): bool => $back['url'] === route('products.create'));
    }

    public function test_back_keeps_the_filters_of_the_list(): void
    {
        $filtered = route('products.index', ['status' => 'low_stock']);

        $this->actingAs($this->owner)->from($filtered)->get(route('products.adjustments.create', $this->product))
            ->assertViewHas('back', fn (array $back): bool => $back['url'] === $filtered);
    }

    public function test_a_cashier_goes_back_from_receipts_to_new_sale(): void
    {
        $this->actingAs($this->cashier)->from(route('sales'))->get(route('receipts.index'))
            ->assertOk()
            ->assertViewHas('back', fn (array $back): bool => $back['url'] === route('sales.create'));
    }
}
