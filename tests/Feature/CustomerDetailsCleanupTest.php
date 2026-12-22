<?php

namespace Tests\Feature;

use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\StoreSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDetailsCleanupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'Asia/Manila'));
        $this->owner = User::query()->create([
            'name' => 'Synthetic owner', 'email' => 'owner@example.test',
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
    }

    public function test_nothing_is_cleared_until_the_owner_turns_it_on(): void
    {
        $sale = $this->sale('WM-OLD', '2020-01-01 09:00');

        $this->artisan('customers:clear-details')->expectsOutput('Sales cleared of customer details: 0.')->assertSuccessful();
        $this->assertSame('Synthetic Buyer', $sale->fresh()->customer_name);

        $this->turnOn('forever', false);
        $this->artisan('customers:clear-details')->assertSuccessful();
        $this->assertSame('Synthetic Buyer', $sale->fresh()->customer_name);
    }

    public function test_only_finished_sales_older_than_the_chosen_time_lose_their_customer_details(): void
    {
        $old = $this->sale('WM-OLD', '2026-06-22 09:59');
        $recent = $this->sale('WM-RECENT', '2026-06-22 10:01');
        $settledLongAgo = $this->sale('WM-SETTLED-OLD', '2026-01-05 09:00');
        $this->unpaid($settledLongAgo, 'settled', ['payment_date' => '2026-03-01 00:00:00']);
        $settledLately = $this->sale('WM-SETTLED-NEW', '2026-01-05 09:00');
        $this->unpaid($settledLately, 'settled', ['payment_date' => '2026-12-01 00:00:00']);
        $pending = $this->sale('WM-PENDING', '2020-01-05 09:00', 'unpaid');
        $this->unpaid($pending, 'pending');
        $cancelled = $this->sale('WM-CANCELLED', '2026-01-05 09:00', 'cancelled');
        $this->unpaid($cancelled, 'cancelled', ['cancelled_at' => '2026-02-01 00:00:00', 'cancelled_by' => $this->owner->id, 'cancel_reason' => 'customer_cancelled']);
        $this->turnOn('6');

        $this->artisan('customers:clear-details', ['--dry-run' => true])->expectsOutput('Sales that would be cleared: 3. Nothing was changed.')->assertSuccessful();
        $this->assertSame('Synthetic Buyer', $old->fresh()->customer_name);

        $this->artisan('customers:clear-details')->expectsOutput('Sales cleared of customer details: 3.')->assertSuccessful();

        foreach ([$old, $settledLongAgo, $cancelled] as $sale) {
            $after = SalesTransaction::query()->withoutGlobalScopes()->findOrFail($sale->id);
            $this->assertSame([null, null, null], [$after->customer_name, $after->customer_contact, $after->delivery_address], $sale->transaction_no);
            $this->assertSame([$sale->transaction_no, '250.00', $sale->payment_status], [$after->transaction_no, $after->total_amount, $after->payment_status]);
            $this->assertEquals($sale->transaction_date, $after->transaction_date);
        }

        foreach ([$recent, $settledLately, $pending] as $sale) {
            $this->assertSame(['Synthetic Buyer', '09000000000', 'Synthetic street'], array_values($sale->fresh()->only(['customer_name', 'customer_contact', 'delivery_address'])), $sale->transaction_no);
        }

        $this->assertDatabaseHas('tbl_store_activity_events', ['event_type' => 'customer_details_cleared', 'actor_id' => $this->owner->id]);
        $this->artisan('customers:clear-details')->expectsOutput('Sales cleared of customer details: 0.');
        $this->assertDatabaseCount('tbl_store_activity_events', 2);

        $this->actingAs($this->owner)->get(route('receipts.index', $settledLongAgo))->assertOk();
        $this->get(route('unpaid.receipt', $settledLongAgo))->assertOk();
        $this->get(route('unpaid.index'))->assertOk();
    }

    public function test_the_setting_is_validated_and_saved(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('profile.settings.edit'))->assertSee('data-confirm-saved="off"', false)
            ->assertSee('name="clear_customer_details" value="off" checked', false);

        $settings = ['theme' => 'light', 'text_size' => 'normal', 'reduce_motion' => '0', 'report_period' => 'daily', 'default_low_stock_threshold' => '', 'receipt_message' => ''];
        $this->patch(route('profile.settings.update'), [...$settings, 'clear_customer_details' => '1'])->assertSessionHasErrors('clear_customer_details');
        $this->patch(route('profile.settings.update'), $settings)->assertSessionHasErrors('clear_customer_details');
        $this->assertNull(app(StoreSettingsService::class)->clearCustomerDetailsAfterMonths());

        $this->patch(route('profile.settings.update'), [...$settings, 'clear_customer_details' => '12'])->assertSessionHasNoErrors();
        $this->assertSame(12, app(StoreSettingsService::class)->clearCustomerDetailsAfterMonths());
        $this->get(route('profile.settings.edit'))->assertSee('data-confirm-saved="12"', false)
            ->assertSee('name="clear_customer_details" value="12" checked', false);
    }

    public function test_it_runs_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'customers:clear-details'));

        $this->assertSame('30 0 * * *', $event?->expression);
        $this->assertSame('Asia/Manila', $event->timezone);
    }

    private function turnOn(string $period, bool $isKnown = true): void
    {
        app(StoreSettingsService::class)->update([StoreSettingsService::CLEAR_CUSTOMER_DETAILS => $period], $this->owner);
        $this->assertSame($isKnown, app(StoreSettingsService::class)->clearCustomerDetailsAfterMonths() !== null);
    }

    private function sale(string $number, string $manilaTime, string $status = 'paid'): SalesTransaction
    {
        return SalesTransaction::query()->create([
            'transaction_no' => $number, 'sale_type' => 'online', 'online_platform' => 'Shopee', 'total_amount' => 250, 'payment_status' => $status,
            'customer_name' => 'Synthetic Buyer', 'customer_contact' => '09000000000', 'delivery_address' => 'Synthetic street',
            'recorded_by' => $this->owner->id, 'transaction_date' => CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc(),
        ]);
    }

    /** @param array<string, mixed> $details */
    private function unpaid(SalesTransaction $sale, string $status, array $details = []): UnpaidPayment
    {
        return UnpaidPayment::query()->create(['transaction_id' => $sale->id, 'amount_paid' => $status === 'settled' ? 250 : 0, 'balance' => $status === 'settled' ? 0 : 250, 'status' => $status, 'updated_by' => $this->owner->id, ...$details]);
    }
}
