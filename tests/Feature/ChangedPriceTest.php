<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangedPriceTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'The price of Fictional Dress changed from ₱650.00 to ₱900.00. Check the new total, then save again.';

    private User $cashier;

    private Product $dress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = User::query()->create([
            'name' => 'Fictional Cashier', 'email' => 'cashier@example.test', 'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Fictional address', 'role' => 'cashier', 'status' => 'active', 'profile_image' => 'default-profile.png',
        ]);
        $category = Category::query()->create(['category_name' => 'Fictional Dresses', 'status' => 'active']);
        $this->dress = Product::query()->create([
            'product_code' => 'FIC-DRESS', 'product_name' => 'Fictional Dress', 'category_id' => $category->id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => '650.00', 'quantity' => 5, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $this->cashier->id, 'updated_by' => $this->cashier->id,
        ]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function forms(): array
    {
        return ['paid' => ['sales', 'items'], 'unpaid' => ['unpaid', 'products']];
    }

    #[DataProvider('forms')]
    public function test_a_price_changed_while_the_form_was_open_is_told_before_saving(string $page, string $field): void
    {
        $this->actingAs($this->cashier)->get(route("{$page}.create"))
            ->assertSee('name="'.$field.'['.$this->dress->id.'][expected_price]" value="650.00"', false);
        $this->dress->update(['price' => '900.00']);

        $this->from(route("{$page}.create"))->post(route("{$page}.store"), $this->form($field, '650.00'))
            ->assertRedirect(route("{$page}.create"))->assertSessionHasErrors([$field => self::MESSAGE]);
        $this->assertDatabaseCount('tbl_sales_transactions', 0);
        $this->assertSame(5, $this->dress->fresh()->quantity);

        $this->followingRedirects()->from(route("{$page}.create"))->post(route("{$page}.store"), $this->form($field, '650.00'))->assertSee(self::MESSAGE)
            ->assertSee('name="'.$field.'['.$this->dress->id.'][expected_price]" value="900.00"', false)
            ->assertSee('name="'.$field.'['.$this->dress->id.'][quantity]" type="number" inputmode="numeric" min="0" max="5" value="2"', false);

        $this->post(route("{$page}.store"), $this->form($field, '900.00'))->assertSessionHasNoErrors();
        $this->assertSame('1800.00', SalesTransaction::query()->sole()->total_amount);
    }

    #[DataProvider('forms')]
    public function test_a_form_without_the_price_still_saves_and_a_broken_price_does_not(string $page, string $field): void
    {
        $this->actingAs($this->cashier)->post(route("{$page}.store"), $this->form($field, 'abc'))->assertSessionHasErrors("{$field}.{$this->dress->id}.expected_price");
        $this->assertDatabaseCount('tbl_sales_transactions', 0);

        $this->post(route("{$page}.store"), $this->form($field, null))->assertSessionHasNoErrors();
        $this->assertSame('1300.00', SalesTransaction::query()->sole()->total_amount);
    }

    #[DataProvider('forms')]
    public function test_a_repeat_of_a_saved_form_shows_the_sale_even_after_a_price_change(string $page, string $field): void
    {
        $form = $this->form($field, '650.00');
        $this->actingAs($this->cashier)->post(route("{$page}.store"), $form)->assertSessionHasNoErrors();
        $this->dress->update(['price' => '900.00']);

        $this->post(route("{$page}.store"), $form)->assertSessionHasNoErrors();
        $this->assertSame('1300.00', SalesTransaction::query()->sole()->total_amount);
    }

    public function test_the_price_sent_by_the_form_never_becomes_the_price_of_the_sale(): void
    {
        $this->actingAs($this->cashier)->post(route('sales.store'), $this->form('items', '1.00'))->assertSessionHasErrors('items');

        $this->assertDatabaseCount('tbl_sales_transactions', 0);
    }

    /** @return array<string, mixed> */
    private function form(string $field, ?string $expectedPrice): array
    {
        return [
            'form_key' => (string) Str::uuid(), 'sale_type' => 'walk_in',
            $field => [$this->dress->id => ['product_id' => $this->dress->id, 'quantity' => 2, 'expected_price' => $expectedPrice]],
            ...($field === 'items' ? ['payment_status' => 'paid'] : ['customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000001', 'amount_paid' => '0']),
        ];
    }
}
