<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\SaleFormGuard;
use App\Services\SalesTransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RepeatedSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private Product $tee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->createUser('cashier@example.test');
        $category = Category::query()->create(['category_name' => 'Fictional Tops', 'status' => 'active']);
        $this->tee = Product::query()->create([
            'product_code' => 'FIC-TEE', 'product_name' => 'Fictional Tee', 'category_id' => $category->id, 'description' => 'Fictional item',
            'collection_date' => '2026-12-01', 'price' => '150.00', 'quantity' => 5, 'low_stock_threshold' => 1, 'image' => 'products/fictional.webp',
            'status' => 'active', 'created_by' => $this->cashier->id, 'updated_by' => $this->cashier->id,
        ]);
    }

    public function test_the_same_paid_form_sent_twice_is_one_sale(): void
    {
        $form = $this->paidForm(2);

        $this->actingAs($this->cashier)->post(route('sales.store'), $form)->assertSessionHasNoErrors();
        $sale = SalesTransaction::query()->sole();
        $this->post(route('sales.store'), $form)
            ->assertRedirect(route('sales.create'))
            ->assertSessionHas('recorded_sale', $sale->id)
            ->assertSessionHas('status', "Sale {$sale->transaction_no} was already recorded, so it was not saved twice.");

        $this->assertDatabaseCount('tbl_sales_transactions', 1);
        $this->assertSame(3, $this->tee->fresh()->quantity);
    }

    public function test_a_repeat_after_the_last_item_was_sold_still_shows_the_sale(): void
    {
        $form = $this->paidForm(5);

        $this->actingAs($this->cashier)->post(route('sales.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('sales.store'), $form)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tbl_sales_transactions', 1);
        $this->assertSame(0, $this->tee->fresh()->quantity);
    }

    public function test_the_same_unpaid_form_sent_twice_is_one_sale_with_one_payment(): void
    {
        $form = $this->unpaidForm();

        $this->actingAs($this->cashier)->post(route('unpaid.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('unpaid.store'), $form)
            ->assertRedirect(route('unpaid.index'))
            ->assertSessionHas('status', 'Unpaid transaction for Fictional B. was already recorded, so it was not saved twice.');

        $this->assertDatabaseCount('tbl_sales_transactions', 1);
        $this->assertDatabaseCount('tbl_unpaid_payments', 1);
        $this->assertDatabaseCount('tbl_unpaid_payment_entries', 1);
        $this->assertSame(4, $this->tee->fresh()->quantity);
    }

    public function test_a_used_form_with_other_contents_asks_and_then_saves_as_a_new_sale(): void
    {
        $form = $this->paidForm(1);
        $this->actingAs($this->cashier)->post(route('sales.store'), $form);
        $sale = SalesTransaction::query()->sole();
        $changed = array_replace_recursive($form, ['items' => [['quantity' => 2]]]);

        $this->from(route('sales.create'))->post(route('sales.store'), $changed)->assertSessionHasErrors([
            'form_key' => "Sale {$sale->transaction_no} was already saved from this form. Save again only if this is another sale.",
        ]);
        $this->assertDatabaseCount('tbl_sales_transactions', 1);

        $page = $this->followingRedirects()->from(route('sales.create'))->post(route('sales.store'), $changed)
            ->assertSee('Save again only if this is another sale.')->getContent();
        $this->assertSame(1, preg_match('/name="form_key" value="([0-9a-f-]{36})"/', $page, $key));
        $this->assertNotSame($form['form_key'], $key[1]);

        $this->post(route('sales.store'), ['form_key' => $key[1]] + $changed)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tbl_sales_transactions', 2);
        $this->assertSame(2, $this->tee->fresh()->quantity);
    }

    public function test_a_changed_first_payment_or_customer_detail_is_not_taken_as_a_repeat(): void
    {
        $form = $this->unpaidForm();
        $this->actingAs($this->cashier)->post(route('unpaid.store'), $form)->assertSessionHasNoErrors();

        foreach ([['amount_paid' => '60.00'], ['customer_contact' => '0000000009'], ['delivery_address' => 'Another fictional street']] as $change) {
            $this->from(route('unpaid.create'))->post(route('unpaid.store'), [...$form, ...$change])->assertSessionHasErrors('form_key');
        }

        $this->assertDatabaseCount('tbl_sales_transactions', 1);
    }

    public function test_another_person_learns_nothing_from_a_used_form(): void
    {
        $form = $this->paidForm(1);
        $this->actingAs($this->cashier)->post(route('sales.store'), $form);

        $this->actingAs($this->createUser('second@example.test'))->from(route('sales.create'))->post(route('sales.store'), $form)
            ->assertSessionHasErrors(['form_key' => 'This form was already used. Check the items, then save again.'])
            ->assertSessionMissing('recorded_sale');
        $this->assertDatabaseCount('tbl_sales_transactions', 1);
    }

    /** The second request passes the first look-up, then meets the sale the other one has just saved. */
    public function test_two_requests_at_the_same_moment_make_one_sale(): void
    {
        $form = $this->paidForm(1);
        $sales = app(SalesTransactionService::class);

        $result = app(SaleFormGuard::class)->record($form, $form['items'], $this->cashier, function () use ($sales, $form): SalesTransaction {
            $sales->createPaidSale($form, $this->cashier);

            return $sales->createPaidSale($form, $this->cashier);
        });

        $this->assertTrue($result['repeated']);
        $this->assertDatabaseCount('tbl_sales_transactions', 1);
        $this->assertSame(4, $this->tee->fresh()->quantity);
    }

    public function test_each_visit_has_its_own_key_and_a_made_up_key_is_refused(): void
    {
        $this->actingAs($this->cashier);
        $keys = array_map(function (string $page): string {
            preg_match('/name="form_key" value="([^"]+)"/', $this->get(route($page))->getContent(), $key);

            return $key[1];
        }, ['sales.create', 'sales.create', 'unpaid.create']);
        $this->assertCount(3, array_unique($keys));

        $this->from(route('sales.create'))->post(route('sales.store'), ['form_key' => 'x'] + $this->paidForm(1))->assertSessionHasErrors('form_key');
    }

    /** @return array<string, mixed> */
    private function paidForm(int $quantity): array
    {
        return [
            'form_key' => (string) Str::uuid(), 'sale_type' => 'walk_in', 'payment_status' => 'paid',
            'items' => [['product_id' => $this->tee->id, 'quantity' => $quantity]],
        ];
    }

    /** @return array<string, mixed> */
    private function unpaidForm(): array
    {
        return [
            'form_key' => (string) Str::uuid(), 'sale_type' => 'walk_in', 'products' => [['product_id' => $this->tee->id, 'quantity' => 1]],
            'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000001', 'amount_paid' => '50.00',
        ];
    }

    private function createUser(string $email): User
    {
        return User::query()->create([
            'name' => 'Fictional Cashier', 'email' => $email, 'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Fictional address', 'role' => 'cashier', 'status' => 'active', 'profile_image' => 'default-profile.png',
        ]);
    }
}
