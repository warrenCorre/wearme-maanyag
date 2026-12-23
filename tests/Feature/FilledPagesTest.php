<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\StoreActivity;
use App\Models\UnpaidPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilledPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Manila'));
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

    private function makeProduct(User $owner, Category $category, string $name): Product
    {
        return Product::query()->create([
            'product_code' => 'F-'.strtoupper(substr(md5($name), 0, 5)),
            'product_name' => $name,
            'category_id' => $category->id,
            'description' => 'Synthetic.',
            'collection_date' => '2026-11-05',
            'price' => 100,
            'quantity' => 5,
            'low_stock_threshold' => 2,
            'image' => 'products/x.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    }

    private function makeSale(User $by, string $number, string $manilaTime, float $total, string $status = 'paid', ?string $customer = null): SalesTransaction
    {
        $sale = SalesTransaction::query()->create([
            'transaction_no' => $number,
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'customer_name' => $customer,
            'total_amount' => $total,
            'payment_status' => $status,
            'recorded_by' => $by->id,
            'transaction_date' => CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc(),
        ]);

        if ($status === 'unpaid') {
            UnpaidPayment::query()->create([
                'transaction_id' => $sale->id,
                'amount_paid' => 0,
                'balance' => $total,
                'status' => 'pending',
                'updated_by' => $by->id,
            ]);
        }

        return $sale;
    }

    public function test_cashiers_page_shows_what_each_cashier_recorded_this_month(): void
    {
        $owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $cashier = $this->makeUser('cashier', 'Synthetic Cashier');
        $this->makeUser('cashier', 'Quiet Cashier')->update(['status' => 'inactive']);
        // Half past midnight on December 1 in Manila is still November 30 in UTC.
        $this->makeSale($cashier, 'S-1', '2026-12-01 00:30', 150);
        $this->makeSale($cashier, 'S-2', '2026-12-10 12:00', 200, 'unpaid', 'Fictional Buyer');
        $this->makeSale($cashier, 'S-3', '2026-11-30 23:30', 900);
        $this->makeSale($cashier, 'S-4', '2026-12-11 12:00', 700, 'cancelled');
        $this->makeSale($owner, 'S-5', '2026-12-11 12:00', 800);

        $response = $this->actingAs($owner)->get(route('cashiers.index'))
            ->assertOk()
            ->assertSee('Login blocked, history kept')
            ->assertSee('Recorded this month')
            ->assertSee('₱350.00');

        $rows = $response->viewData('cashiers')->keyBy('name');
        $this->assertSame(2, (int) $rows['Synthetic Cashier']->month_sales_count);
        $this->assertEqualsWithDelta(350, (float) $rows['Synthetic Cashier']->month_sales_total, 0.001);
        $this->assertSame(0, (int) $rows['Quiet Cashier']->month_sales_count);
    }

    public function test_categories_page_charts_products_and_counts_empty_categories(): void
    {
        $owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $this->actingAs($owner)->get(route('categories.index'))->assertOk()->assertDontSee('Products per category');

        $tops = Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);
        $bags = Category::query()->create(['category_name' => 'Bags', 'status' => 'active']);
        Category::query()->create(['category_name' => 'Shoes', 'status' => 'active']);
        $this->makeProduct($owner, $tops, 'Top one');
        $this->makeProduct($owner, $tops, 'Top two');
        $this->makeProduct($owner, $bags, 'Bag one');

        $this->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Products per category')
            ->assertSee('width: 100%', false)
            ->assertSee('width: 50%', false)
            ->assertSee('1 category has no products yet.');
    }

    public function test_owner_sees_the_longest_waiting_unpaid_sales_first(): void
    {
        $owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $this->makeSale($owner, 'U-1', '2026-12-14 23:50', 100, 'unpaid', 'Newer Buyer');
        $this->makeSale($owner, 'U-2', '2026-12-03 08:00', 300, 'unpaid', 'Older Buyer');

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSee('Waiting longest')
            ->assertSee('12 days')
            ->assertDontSee('Follow up first');

        $this->makeSale($owner, 'U-3', '2026-12-15 08:00', 100, 'unpaid', 'Third Buyer');
        $this->makeSale($owner, 'U-4', '2026-12-15 09:00', 100, 'unpaid', 'Fourth Buyer');

        $response = $this->get(route('unpaid.index'))
            ->assertOk()
            ->assertSeeInOrder(['Follow up first', 'Older Buyer', 'Waiting 12 days', 'Newer Buyer', 'Waiting 1 day', 'Third Buyer', 'Recorded today']);
        $this->assertSame([1, 1, 1], $response->viewData('followUps')->pluck('page')->all());

        $this->get(route('unpaid.index', ['tab' => 'history']))->assertOk()->assertDontSee('Follow up first');
    }

    public function test_follow_ups_on_a_later_page_link_to_that_page(): void
    {
        $owner = $this->makeUser('store_owner', 'Synthetic Owner');
        foreach (range(1, 17) as $day) {
            $this->makeSale($owner, 'U-'.$day, '2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).' 08:00', 100, 'unpaid', 'Buyer '.$day);
        }

        $response = $this->actingAs($owner)->get(route('unpaid.index'))->assertOk();

        $this->assertSame([2, 2, 1], $response->viewData('followUps')->pluck('page')->all());
        $response->assertSee('href="'.route('unpaid.index', ['page' => 2]).'"', false);
    }

    public function test_cashiers_do_not_get_the_follow_up_list(): void
    {
        $cashier = $this->makeUser('cashier', 'Synthetic Cashier');
        foreach (range(1, 5) as $day) {
            $this->makeSale($cashier, 'U-'.$day, '2026-12-0'.$day.' 08:00', 300, 'unpaid', 'Buyer '.$day);
        }

        $response = $this->actingAs($cashier)->get(route('unpaid.index'))
            ->assertOk()
            ->assertDontSee('Follow up first')
            ->assertDontSee('Waiting longest');
        $this->assertTrue($response->viewData('followUps')->isEmpty());
    }

    public function test_archive_explains_what_can_be_done_even_when_empty(): void
    {
        $this->actingAs($this->makeUser('store_owner', 'Synthetic Owner'))->get(route('products.archive.index'))
            ->assertOk()
            ->assertSee('Nothing archived')
            ->assertSee('Only for products that were never sold or adjusted.');
    }

    public function test_profile_lists_only_the_persons_own_activity_and_names_records_for_the_owner_only(): void
    {
        $owner = $this->makeUser('store_owner', 'Synthetic Owner');
        $cashier = $this->makeUser('cashier', 'Synthetic Cashier');
        $category = Category::query()->create(['category_name' => 'Named Category', 'status' => 'active']);
        StoreActivity::query()->create(['event_type' => 'category_updated', 'subject_type' => 'category', 'subject_id' => $category->id, 'actor_id' => $owner->id]);
        StoreActivity::query()->create(['event_type' => 'category_created', 'subject_type' => 'category', 'subject_id' => $category->id, 'actor_id' => $cashier->id]);

        $this->actingAs($owner)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Category edited')
            ->assertSee('Named Category · Today, 10:00 AM')
            ->assertDontSee('Category added');

        $this->actingAs($cashier)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Category added')
            ->assertDontSee('Named Category')
            ->assertDontSee('Category edited');
    }
}
