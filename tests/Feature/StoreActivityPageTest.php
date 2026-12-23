<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\StoreActivity;
use App\Models\User;
use App\Services\StoreActivityHistoryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreActivityPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-24 10:00', 'Asia/Manila'));
        $this->owner = $this->account('store_owner', 'Olive Owner');
        $this->cashier = $this->account('cashier', 'Casey Cashier');
    }

    public function test_only_the_owner_can_open_the_page_and_sees_the_button_on_profile(): void
    {
        $this->get(route('profile.activity'))->assertRedirect(route('login'));
        $this->actingAs($this->cashier)->get(route('profile.activity'))->assertForbidden();
        $this->get(route('profile.show'))->assertOk()->assertDontSee(route('profile.activity'), false);

        $this->actingAs($this->owner)->get(route('profile.show'))->assertOk()->assertSee(route('profile.activity'), false);
        $this->get(route('profile.activity'))->assertOk()->assertSee('No activity yet');
    }

    public function test_it_shows_who_did_what_without_amounts_or_customers(): void
    {
        $sale = $this->sale('TXN-CANCELLED-1');
        $this->event('sale_cancelled', 'sale', $sale->id, $this->owner);
        $this->event('sale_created_unpaid', 'sale', $sale->id, $this->cashier, '2026-12-24 09:00');

        $this->actingAs($this->owner)->get(route('profile.activity'))->assertOk()
            ->assertSeeInOrder(['Unpaid sale cancelled', 'TXN-CANCELLED-1', 'Olive Owner', 'Unpaid sale recorded', 'TXN-CANCELLED-1', 'Casey Cashier', 'Dec 24, 2026 9:00 AM'])
            ->assertDontSee('Fictional Buyer')
            ->assertDontSee('4,321');
    }

    public function test_names_of_archived_products_and_removed_cashiers_stay(): void
    {
        $category = Category::query()->create(['category_name' => 'Test tops', 'status' => 'active']);
        $product = Product::query()->create(['category_id' => $category->id, 'product_code' => 'TEST-001', 'product_name' => 'Old Denim', 'description' => 'Synthetic item', 'image' => '', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id, 'price' => 100, 'quantity' => 1, 'low_stock_threshold' => 1, 'status' => 'active']);
        $this->event('product_archived', 'product', $product->id, $this->cashier);
        $this->event('product_deleted', 'product', 999, $this->owner);
        $product->delete();
        $this->cashier->delete();

        $this->actingAs($this->owner)->get(route('profile.activity'))->assertOk()
            ->assertSee('Old Denim')->assertSee('Casey Cashier')->assertSee('Product permanently removed');
    }

    public function test_type_person_and_date_filters_work_together(): void
    {
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-BY-CASHIER')->id, $this->cashier);
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-BY-OWNER')->id, $this->owner);
        $this->event('profile_updated', 'user', $this->cashier->id, $this->cashier);
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-LAST-WEEK')->id, $this->cashier, '2026-12-17 12:00');

        $this->actingAs($this->owner)
            ->get(route('profile.activity', ['type' => 'sales', 'person' => $this->cashier->id, 'from' => '2026-12-24', 'to' => '2026-12-24']))
            ->assertOk()->assertSee('TXN-BY-CASHIER')
            ->assertDontSee('TXN-BY-OWNER')->assertDontSee('TXN-LAST-WEEK')->assertDontSee('Profile updated');
    }

    public function test_dates_follow_philippine_days(): void
    {
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-FIRST-MINUTE')->id, $this->owner, '2026-12-20 00:00');
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-LAST-MINUTE')->id, $this->owner, '2026-12-20 23:59');
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-DAY-BEFORE')->id, $this->owner, '2026-12-19 23:59');
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-DAY-AFTER')->id, $this->owner, '2026-12-21 00:00');
        $this->actingAs($this->owner);

        $this->get(route('profile.activity', ['from' => '2026-12-20', 'to' => '2026-12-20']))
            ->assertSee('TXN-FIRST-MINUTE')->assertSee('TXN-LAST-MINUTE')->assertDontSee('TXN-DAY-BEFORE')->assertDontSee('TXN-DAY-AFTER');
        $this->get(route('profile.activity', ['from' => '', 'to' => '2026-12-19']))
            ->assertSee('TXN-DAY-BEFORE')->assertDontSee('TXN-FIRST-MINUTE')->assertDontSee('Showing unfiltered results');
    }

    public function test_automatic_clearing_is_not_blamed_on_a_person(): void
    {
        $this->event('customer_details_cleared', 'store_setting', 1, $this->owner);
        $this->actingAs($this->owner);

        $this->get(route('profile.activity'))->assertSee('Old customer details cleared')->assertSee('Automatic');
        $this->get(route('profile.activity', ['person' => $this->owner->id]))->assertDontSee('Old customer details cleared');
        $this->get(route('profile.show'))->assertDontSee('Old customer details cleared');
    }

    public function test_wrong_filters_show_a_message_and_the_whole_list(): void
    {
        $this->event('profile_updated', 'user', $this->owner->id, $this->owner);
        $this->actingAs($this->owner);

        foreach ([['type' => 'secrets'], ['person' => 'abc'], ['from' => '2026-12-24', 'to' => '2026-12-01'], ['from' => ['x']]] as $filters) {
            $this->get(route('profile.activity', $filters))->assertOk()
                ->assertSee('Showing unfiltered results')->assertSee('Profile updated');
        }
    }

    public function test_long_lists_are_split_into_pages_that_keep_the_filters(): void
    {
        foreach (range(1, 16) as $number) {
            $this->event('sale_created_paid', 'sale', $this->sale("TXN-PAGE-{$number}-END")->id, $this->cashier);
        }
        $this->actingAs($this->owner);

        $this->get(route('profile.activity', ['type' => 'sales']))
            ->assertSee('TXN-PAGE-16-END')->assertDontSee('TXN-PAGE-1-END')->assertSee('type=sales&amp;page=2', false);
        $this->get(route('profile.activity', ['type' => 'sales', 'page' => 2]))->assertSee('TXN-PAGE-1-END')->assertDontSee('TXN-PAGE-16-END');
    }

    public function test_a_longer_list_needs_no_more_queries(): void
    {
        $history = app(StoreActivityHistoryService::class);
        $queries = function () use ($history): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $history->page([]);

            return count(DB::getQueryLog());
        };
        $this->event('sale_created_paid', 'sale', $this->sale('TXN-ONE')->id, $this->cashier);
        $forOne = $queries();
        foreach (range(1, 12) as $number) {
            $this->event('sale_created_paid', 'sale', $this->sale("TXN-MORE-{$number}")->id, $number % 2 ? $this->cashier : $this->owner);
        }

        $this->assertSame($forOne, $queries());
    }

    private function account(string $role, string $name): User
    {
        return User::query()->create([
            'name' => $name, 'email' => $role.'@example.test', 'password' => 'synthetic-password', 'phone' => '09170000000',
            'address' => 'Synthetic address', 'role' => $role, 'status' => 'active', 'profile_image' => 'default-profile.png',
        ]);
    }

    private function sale(string $number): SalesTransaction
    {
        return SalesTransaction::query()->create([
            'recorded_by' => $this->owner->id, 'transaction_no' => $number, 'sale_type' => 'online', 'online_platform' => 'Facebook', 'payment_status' => SalesTransaction::CANCELLED,
            'customer_name' => 'Fictional Buyer', 'total_amount' => 4321, 'transaction_date' => now(),
        ]);
    }

    private function event(string $type, string $subject, int $subjectId, User $actor, ?string $at = null): void
    {
        $event = new StoreActivity(['event_type' => $type, 'subject_type' => $subject, 'subject_id' => $subjectId, 'actor_id' => $actor->id]);
        $event->created_at = $at === null ? now() : CarbonImmutable::parse($at, 'Asia/Manila')->utc();
        $event->save();
    }
}
