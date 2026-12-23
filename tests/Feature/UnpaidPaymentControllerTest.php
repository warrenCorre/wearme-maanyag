<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\UnpaidPaymentEntry;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UnpaidPaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_records_and_views_a_multi_item_sale_with_one_balance(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();

        $this->actingAs($owner)->get(route('unpaid.create'))
            ->assertSee('name="delivery_address"', false)
            ->assertDontSee('name="item_description"', false);

        $this->actingAs($owner)->post(route('unpaid.store'), $this->salePayload($products))
            ->assertRedirect(route('unpaid.index'))->assertSessionHasNoErrors();

        $sale = SalesTransaction::query()->firstOrFail();
        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'customer_name' => 'Synthetic Customer', 'delivery_address' => 'Synthetic address', 'total_amount' => '20.00']);
        $this->assertDatabaseHas('tbl_unpaid_payments', ['transaction_id' => $sale->id, 'amount_paid' => '5.00', 'balance' => '15.00']);
        $this->assertDatabaseCount('tbl_unpaid_payments', 1);
        $this->assertDatabaseCount('tbl_sales_transaction_items', 2);
        $summary = app(DashboardService::class)->unpaidSummary();
        $this->assertSame(1, $summary['pending_count']);
        $this->assertSame(15.0, $summary['outstanding_balance']);

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()->assertSee('Synthetic Customer')->assertSee('Synthetic Shirt')->assertSee('Synthetic Jacket')
            ->assertSee('data-items="[{&quot;', false)
            ->assertDontSee('&amp;quot;', false);
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()->assertSee('Synthetic Customer')->assertSee('Synthetic Jacket');
    }

    public function test_the_recording_page_uses_the_product_table_and_keeps_the_entry_after_an_error(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $product = $products[0];
        $payload = [...$this->salePayload($products), 'customer_name' => '', 'products' => [$product->id => ['product_id' => $product->id, 'quantity' => 2]]];

        $this->actingAs($owner)->get(route('unpaid.create'))
            ->assertOk()
            ->assertSeeInOrder(['Walk-in sales', 'Customer details', 'Select products', 'Transaction summary', 'Paid now', 'Balance to collect'])
            ->assertSee('name="products['.$product->id.'][quantity]"', false)
            ->assertSee('Add one '.$product->product_name);

        $this->actingAs($owner)->from(route('unpaid.create'))->followingRedirects()->post(route('unpaid.store'), $payload)
            ->assertOk()
            ->assertSee('The customer name field is required.')
            ->assertSee('value="2" data-quantity-input', false);
        $this->assertDatabaseCount('tbl_sales_transactions', 0);

        $this->actingAs($owner)->post(route('unpaid.store'), [...$payload, 'customer_name' => 'Synthetic Customer'])
            ->assertSessionHasNoErrors()->assertRedirect(route('unpaid.index'));
        $this->assertSame(2, (int) SalesTransaction::query()->firstOrFail()->items()->sole()->quantity);
    }

    public function test_unpaid_sale_date_displays_philippine_time_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 16:30:00', 'UTC'));
        [$owner, $products] = $this->createOwnerAndProducts();

        $this->actingAs($owner)->post(route('unpaid.store'), $this->salePayload($products))
            ->assertRedirect(route('unpaid.index'));

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()->assertSee('Dec 03, 2026 12:30 AM');
    }

    public function test_unpaid_sale_requires_customer_details_and_valid_delivery_address(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $invalid = $this->salePayload($products);
        unset($invalid['customer_name'], $invalid['customer_contact']);
        $invalid['delivery_address'] = str_repeat('x', 256);

        $this->actingAs($owner)->post(route('unpaid.store'), $invalid)
            ->assertSessionHasErrors(['customer_name', 'customer_contact', 'delivery_address']);

        $this->assertDatabaseCount('tbl_sales_transactions', 0);
        $this->assertDatabaseCount('tbl_unpaid_payments', 0);
        $this->assertSame(3, $products[0]->fresh()->quantity);
    }

    public function test_owner_can_record_later_payments_without_changing_sale_items_or_stock(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->actingAs($owner)->post(route('unpaid.store'), $this->salePayload($products));
        $sale = SalesTransaction::query()->sole();
        $payment = UnpaidPayment::query()->firstOrFail();

        $this->pay($owner, $sale, '5.00')->assertRedirect(route('unpaid.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_unpaid_payments', ['id' => $payment->id, 'amount_paid' => '10.00', 'balance' => '10.00']);
        $this->pay($owner, $sale, '5.00')->assertSessionHasErrors('payment_amount');
        $this->pay($owner, $sale, '10.00', '10.00')->assertRedirect(route('unpaid.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_unpaid_payments', ['id' => $payment->id, 'amount_paid' => '20.00', 'balance' => '0.00', 'status' => 'settled']);
        $this->assertDatabaseCount('tbl_sales_transaction_items', 2);
        $this->assertSame(2, $products[0]->fresh()->quantity);
        $this->assertSame(2, $products[1]->fresh()->quantity);
    }

    public function test_owner_can_update_sale_customer_details_and_settle_payment_without_more_stock_changes(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->actingAs($owner)->post(route('unpaid.store'), $this->salePayload($products));
        $sale = SalesTransaction::query()->firstOrFail();
        $payment = UnpaidPayment::query()->firstOrFail();

        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), [
            'customer_name' => 'Updated Synthetic Customer',
            'customer_contact' => '0000000002',
            'delivery_address' => null,
            'payment_amount' => '15.00', 'expected_amount_paid' => '5.00',
        ])->assertRedirect(route('unpaid.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'customer_name' => 'Updated Synthetic Customer', 'customer_contact' => '0000000002', 'delivery_address' => null, 'payment_status' => 'paid']);
        $this->assertDatabaseHas('tbl_unpaid_payments', ['id' => $payment->id, 'amount_paid' => '20.00', 'balance' => '0.00', 'status' => 'settled']);
        $this->assertDatabaseCount('tbl_unpaid_payments', 1);
        $this->assertSame(2, $products[0]->fresh()->quantity);
        $this->assertSame(2, $products[1]->fresh()->quantity);
    }

    public function test_guests_must_sign_in_and_cashiers_can_record_unpaid_sales(): void
    {
        [, $products] = $this->createOwnerAndProducts();
        $cashier = $this->createUser('cashier');
        $payload = $this->salePayload($products);

        $this->post(route('unpaid.store'), $payload)->assertRedirect(route('login'));
        $this->assertDatabaseCount('tbl_sales_transactions', 0);

        $this->actingAs($cashier)->post(route('unpaid.store'), $payload)->assertRedirect(route('unpaid.index'));
        $this->assertDatabaseHas('tbl_sales_transactions', ['recorded_by' => $cashier->id, 'payment_status' => 'partially_paid']);
        $this->assertDatabaseHas('tbl_unpaid_payment_entries', ['recorded_by' => $cashier->id, 'entry_type' => 'initial']);
    }

    public function test_cashier_sees_short_names_without_contacts_totals_or_history(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0], ['customer_name' => 'Maria Clara Santos', 'customer_contact' => '09170000001']);
        $cashier = $this->createUser('cashier');

        $this->actingAs($cashier)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSee('Maria S.')
            ->assertDontSee('Maria Clara Santos')
            ->assertDontSee('09170000001')
            ->assertDontSee('Outstanding balance')
            ->assertDontSee('>History</a>', false)
            ->assertDontSee('Payment history')
            ->assertSee(route('unpaid.transaction.update', $sale), false);

        $this->actingAs($cashier)->get(route('unpaid.index', ['q' => '0917']))->assertOk()->assertDontSee('Maria S.');
        $this->actingAs($cashier)->get(route('unpaid.index', ['tab' => 'history']))->assertForbidden();
        $this->actingAs($cashier)->get(route('unpaid.receipt', $sale))->assertForbidden();

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()->assertSee('Maria Clara Santos')->assertSee('09170000001')->assertSee('>History</a>', false);
    }

    public function test_history_tab_lists_only_settled_sales_and_receipt_fragment_shows_details(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $pending = $this->recordSale($owner, $products[0], ['customer_name' => 'Pending Buyer']);
        $settled = $this->recordSale($owner, $products[1], ['customer_name' => 'Settled Buyer']);
        $this->pay($owner, $settled, '5.00');
        $this->flushSession();

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()->assertSee('Pending Buyer')->assertDontSee('Settled Buyer')
            ->assertSee('>History</a>', false);

        $this->assertSame(['Settled Buyer'], $this->listedCustomers($owner, ['tab' => 'history']));
        $this->actingAs($owner)->get(route('unpaid.index', ['tab' => 'history']))
            ->assertOk()->assertSee('Settled Buyer')
            ->assertSee('Paid')->assertSee(route('unpaid.receipt', $settled), false);

        $this->actingAs($owner)->get(route('unpaid.receipt', $settled))
            ->assertOk()->assertSee('Settled Buyer')->assertSee('Synthetic Jacket')->assertSee('PAID IN FULL')
            ->assertDontSee('<html', false);
        $this->actingAs($owner)->get(route('unpaid.receipt', $pending))->assertNotFound();
    }

    public function test_owner_downloads_a_receipt_roll_pdf_for_a_settled_sale_only(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $pending = $this->recordSale($owner, $products[0], ['customer_name' => 'Pending Buyer']);
        $settled = $this->recordSale($owner, $products[1], ['customer_name' => 'Settled Buyer']);
        $this->pay($owner, $settled, '5.00');

        foreach (['80', '58'] as $width) {
            $response = $this->actingAs($owner)->get(route('unpaid.receipt.pdf', [$settled, 'width' => $width]))->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('receipt-'.$settled->transaction_no.'.pdf', $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->actingAs($owner)->get(route('unpaid.receipt.pdf', $pending))->assertNotFound();
    }

    public function test_receipt_rejects_sales_without_an_unpaid_record(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->recordSale($owner, $products[0]);
        $paidSale = SalesTransaction::query()->create([
            'transaction_no' => 'SYN-PAID-1', 'sale_type' => 'walk_in', 'online_platform' => '', 'total_amount' => '10.00',
            'payment_status' => 'paid', 'transaction_date' => now(),
            'recorded_by' => $owner->id,
        ]);

        $this->actingAs($owner)->get(route('unpaid.receipt', $paidSale))->assertNotFound();
        $this->actingAs($owner)->get(route('unpaid.receipt.pdf', $paidSale))->assertNotFound();
    }

    /**
     * The customers in the list itself. The page also names the longest-waiting customer in a card that filters do not change.
     *
     * @param  array<string, string>  $filters
     * @return list<string>
     */
    private function listedCustomers(User $owner, array $filters): array
    {
        return $this->actingAs($owner)->get(route('unpaid.index', $filters))->assertOk()
            ->viewData('transactions')->pluck('customer_name')->all();
    }

    public function test_type_filter_search_and_manila_date_range_narrow_the_list(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 02:00:00', 'UTC'));
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->recordSale($owner, $products[0], ['customer_name' => 'Alpha Buyer']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 02:00:00', 'UTC'));
        $this->recordSale($owner, $products[1], ['customer_name' => 'Bravo Buyer', 'sale_type' => 'walk_in', 'online_platform' => null]);

        $this->assertSame(['Alpha Buyer'], $this->listedCustomers($owner, ['type' => 'online']));
        $this->assertSame(['Bravo Buyer'], $this->listedCustomers($owner, ['type' => 'walk_in']));
        $this->assertSame(['Bravo Buyer'], $this->listedCustomers($owner, ['q' => 'jacket']));
        $this->assertSame([], $this->listedCustomers($owner, ['q' => '%']));

        $this->assertSame(['Alpha Buyer'], $this->listedCustomers($owner, ['range' => 'custom', 'from' => '2026-12-03', 'to' => '2026-12-03']));
        $this->assertSame(['Bravo Buyer'], $this->listedCustomers($owner, ['from' => '2026-12-04']));
    }

    public function test_summary_cards_ignore_filters_and_invalid_filters_fall_back_to_unfiltered_results(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->recordSale($owner, $products[0], ['customer_name' => 'Alpha Buyer']);
        $this->recordSale($owner, $products[1], ['customer_name' => 'Bravo Buyer']);

        $this->actingAs($owner)->get(route('unpaid.index', ['q' => 'Alpha']))
            ->assertSee('Alpha Buyer')->assertDontSee('Bravo Buyer')->assertSee('₱10.00');

        $this->actingAs($owner)->get(route('unpaid.index', ['from' => '2026-12-05', 'to' => '2026-12-01']))
            ->assertOk()->assertSee('Showing unfiltered results.')
            ->assertSee('Alpha Buyer')->assertSee('Bravo Buyer');
    }

    public function test_cashier_cannot_open_history_or_sale_details(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0]);
        $cashier = $this->createUser('cashier');

        auth()->logout();
        $this->get(route('unpaid.receipt', $sale))->assertRedirect(route('login'));
        $this->get(route('unpaid.receipt.pdf', $sale))->assertRedirect(route('login'));
        $this->actingAs($cashier)->get(route('unpaid.index', ['tab' => 'history']))->assertForbidden();
        $this->actingAs($cashier)->get(route('unpaid.receipt', $sale))->assertForbidden();
        $this->actingAs($cashier)->get(route('unpaid.receipt.pdf', $sale))->assertForbidden();
    }

    public function test_history_leads_with_settled_date_and_sorts_and_filters_by_it(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 02:00:00', 'UTC'));
        $first = $this->recordSale($owner, $products[0], ['customer_name' => 'Recorded First']);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 02:00:00', 'UTC'));
        $second = $this->recordSale($owner, $products[1], ['customer_name' => 'Recorded Second']);

        $this->travelTo(CarbonImmutable::parse('2026-12-04 02:00:00', 'UTC'));
        $this->pay($owner, $second, '5.00');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 02:00:00', 'UTC'));
        $this->pay($owner, $first, '5.00');
        $this->flushSession();

        $this->actingAs($owner)->get(route('unpaid.index', ['tab' => 'history']))->assertOk()
            ->assertSeeInOrder(['Recorded First', 'Dec 05, 2026 10:00 AM', 'Recorded Dec 01, 2026 10:00 AM', 'Recorded Second', 'Dec 04, 2026 10:00 AM', 'Recorded Dec 02, 2026 10:00 AM'])
            ->assertSee('Settled and recorded');

        $this->actingAs($owner)->get(route('unpaid.index', ['tab' => 'history', 'range' => 'custom', 'from' => '2026-12-05', 'to' => '2026-12-05']))
            ->assertSee('Recorded First')->assertDontSee('Recorded Second');
        $this->actingAs($owner)->get(route('unpaid.index', ['tab' => 'history', 'from' => '2026-12-01', 'to' => '2026-12-02']))
            ->assertDontSee('Recorded First')->assertDontSee('Recorded Second');
    }

    public function test_ledger_records_initial_and_later_payments_and_matches_the_cumulative_total(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0], ['amount_paid' => '3.00']);
        $payment = $sale->unpaidPayment;

        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '2.50', 'expected_amount_paid' => '3.00',
        ])->assertSessionHasNoErrors();
        $this->pay($owner, $sale, '4.50', '5.50')->assertSessionHasNoErrors();

        $entries = $payment->fresh()->entries;
        $this->assertSame(['initial', 'payment', 'payment'], $entries->pluck('entry_type')->all());
        $this->assertSame(['3.00', '2.50', '4.50'], $entries->pluck('amount')->all());
        $this->assertSame(['7.00', '4.50', '0.00'], $entries->pluck('balance_after')->all());
        $this->assertEqualsWithDelta(10.0, (float) $entries->sum('amount'), 0.001);
        $this->assertDatabaseHas('tbl_unpaid_payments', ['id' => $payment->id, 'amount_paid' => '10.00', 'balance' => '0.00', 'status' => 'settled']);
        $this->assertSame($owner->id, $entries->last()->recorded_by);
    }

    public function test_new_payment_workflow_rejects_stale_forms_overpayment_and_blank_saves_without_entries(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0]);
        $payment = $sale->unpaidPayment;

        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '1.00', 'expected_amount_paid' => '2.00',
        ])->assertSessionHasErrors('payment_amount');
        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '5.01', 'expected_amount_paid' => '5.00',
        ])->assertSessionHasErrors('payment_amount');
        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '0', 'expected_amount_paid' => '5.00',
        ])->assertSessionHasErrors('payment_amount');
        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '', 'expected_amount_paid' => '5.00',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_unpaid_payments', ['id' => $payment->id, 'amount_paid' => '5.00', 'balance' => '5.00']);
        $this->assertSame(1, $payment->entries()->count());
        $this->assertSame('Renamed Buyer', $sale->fresh()->customer_name);
    }

    public function test_pay_full_balance_through_the_workflow_settles_the_sale(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0]);

        $this->actingAs($owner)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '5.00', 'expected_amount_paid' => '5.00',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'payment_status' => 'paid']);
        $this->assertDatabaseHas('tbl_unpaid_payment_entries', ['unpaid_payment_id' => $sale->unpaidPayment->id, 'amount' => '5.00', 'balance_after' => '0.00']);
        $this->assertSame(2, $products[0]->fresh()->quantity);
    }

    public function test_update_modal_markup_lists_items_payment_controls_and_history(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $this->recordSale($owner, $products[0], ['customer_name' => 'Pending Buyer']);

        $this->actingAs($owner)->get(route('unpaid.index'))->assertOk()
            ->assertSee('Items in this sale')->assertSee('Record new payment')->assertSee('Pay all')
            ->assertSee('Payment history')->assertSee('Remaining balance after this payment')
            ->assertSee('SYN-0')->assertSee('Synthetic Shirt')->assertSee('Paid at recording')
            ->assertDontSee('Total Amount Paid So Far');
    }

    public function test_migration_backfills_one_legacy_entry_for_sales_with_prior_payments(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0]);
        $payment = $sale->unpaidPayment;

        Schema::drop('tbl_unpaid_payment_entries');
        (require base_path('database/migrations/2026_12_09_153646_create_tbl_unpaid_payment_entries_table.php'))->up();

        $entry = $payment->fresh()->entries->sole();
        $this->assertSame('legacy', $entry->entry_type);
        $this->assertSame('5.00', $entry->amount);
        $this->assertSame('5.00', $entry->balance_after);
        $this->assertSame($owner->id, $entry->recorded_by);

        $factoryEntry = UnpaidPaymentEntry::factory()->create(['unpaid_payment_id' => $payment->id, 'recorded_by' => $owner->id]);
        $this->assertSame($payment->id, $factoryEntry->unpaidPayment->id);
    }

    public function test_cashier_records_a_payment_but_cannot_rename_the_customer_and_nobody_can_add_items(): void
    {
        [$owner, $products] = $this->createOwnerAndProducts();
        $sale = $this->recordSale($owner, $products[0], ['customer_name' => 'Original Buyer', 'customer_contact' => '0000000001']);
        $cashier = $this->createUser('cashier');

        $this->actingAs($cashier)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
            'payment_amount' => '1.00', 'expected_amount_paid' => '5.00',
        ])->assertRedirect(route('unpaid.index'));

        $this->assertDatabaseHas('tbl_sales_transactions', ['id' => $sale->id, 'customer_name' => 'Original Buyer', 'customer_contact' => '0000000001']);
        $this->assertSame('Unpaid transaction for Original B. updated successfully.', session('status'));
        $this->assertDatabaseHas('tbl_unpaid_payment_entries', ['entry_type' => 'payment', 'amount' => '1.00', 'recorded_by' => $cashier->id]);

        foreach ([$cashier, $owner] as $user) {
            $this->actingAs($user)->patch(route('unpaid.transaction.update', $sale), $this->detailsPayload() + [
                'expected_amount_paid' => '6.00', 'products' => [['product_id' => $products[1]->id, 'quantity' => 1]],
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(1, $sale->items()->count());
        $this->assertSame('10.00', $sale->fresh()->total_amount);
        $this->assertSame(3, $products[1]->fresh()->quantity);
    }

    private function pay(User $user, SalesTransaction $sale, string $amount, string $alreadyPaid = '5.00'): TestResponse
    {
        return $this->actingAs($user)->patch(route('unpaid.transaction.update', $sale), [
            ...$sale->only(['customer_name', 'customer_contact', 'delivery_address']),
            'payment_amount' => $amount, 'expected_amount_paid' => $alreadyPaid,
        ]);
    }

    /** @return array<string, string> */
    private function detailsPayload(): array
    {
        return ['customer_name' => 'Renamed Buyer', 'customer_contact' => '0000000009'];
    }

    /** @param array<string, mixed> $overrides */
    private function recordSale(User $owner, Product $product, array $overrides = []): SalesTransaction
    {
        $payload = array_merge($this->salePayload([$product]), $overrides);
        $this->actingAs($owner)->post(route('unpaid.store'), $payload)->assertSessionHasNoErrors();
        $this->flushSession();

        return SalesTransaction::query()->latest('id')->firstOrFail();
    }

    /** @return array{0: User, 1: array<int, Product>} */
    private function createOwnerAndProducts(): array
    {
        $owner = $this->createUser('store_owner');
        $category = Category::query()->create(['category_name' => 'Synthetic category', 'status' => 'active']);
        $products = [];

        foreach (['Synthetic Shirt', 'Synthetic Jacket'] as $index => $name) {
            $products[] = Product::query()->create([
                'product_code' => "SYN-{$index}", 'product_name' => $name,
                'category_id' => $category->id, 'description' => 'Synthetic product',
                'collection_date' => '2026-11-05', 'price' => '10.00', 'quantity' => 3,
                'low_stock_threshold' => 1, 'image' => 'products/synthetic.jpg',
                'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
            ]);
        }

        return [$owner, $products];
    }

    private function createUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $role.'@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => 'active',
        ]);
    }

    /** @param array<int, Product> $products
     * @return array<string, mixed>
     */
    private function salePayload(array $products): array
    {
        return [
            'sale_type' => 'online',
            'online_platform' => 'Facebook',
            'products' => array_map(fn (Product $product): array => ['product_id' => $product->id, 'quantity' => 1], $products),
            'customer_name' => 'Synthetic Customer',
            'customer_contact' => '0000000001',
            'delivery_address' => 'Synthetic address',
            'amount_paid' => '5.00',
        ];
    }
}
