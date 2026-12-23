<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ViewErrorBag;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class OwnerListFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name, string $email, string $status = 'active'): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'synthetic-password',
            'phone' => '09'.random_int(100000000, 999999999),
            'address' => 'Synthetic address',
            'role' => $role,
            'profile_image' => 'default-profile.png',
            'status' => $status,
        ]);
    }

    private function makeProduct(User $owner, string $name, int $quantity = 10): Product
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Tops'], ['status' => 'active']);

        return Product::query()->create([
            'product_code' => 'F-'.strtoupper(substr(md5($name), 0, 5)),
            'product_name' => $name,
            'category_id' => $category->id,
            'description' => 'Synthetic.',
            'collection_date' => '2026-11-05',
            'price' => 100,
            'quantity' => $quantity,
            'low_stock_threshold' => 2,
            'image' => 'products/x.jpg',
            'status' => 'active',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    }

    private function makeSale(User $by, Product $product, string $no, string $utcDate, int $qty = 1): SalesTransaction
    {
        $sale = SalesTransaction::query()->create([
            'transaction_no' => $no,
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'total_amount' => 100 * $qty,
            'payment_status' => 'paid',
            'recorded_by' => $by->id,
            'transaction_date' => $utcDate,
        ]);
        SalesTransactionItem::query()->create([
            'transaction_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'unit_price' => 100,
            'subtotal' => 100 * $qty,
        ]);

        return $sale;
    }

    public function test_sales_list_filters_by_range_with_manila_boundaries_and_search(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $cashier = $this->makeUser('cashier', 'Michael Cashier', 'c@example.test');
        $jacket = $this->makeProduct($owner, 'Denim Jacket');
        $belt = $this->makeProduct($owner, 'Leather Belt');
        $this->makeSale($cashier, $jacket, 'TXN-TODAY', '2026-12-09 17:00:00');
        $this->makeSale($owner, $belt, 'TXN-OLD', '2026-11-01 02:00:00');

        $this->actingAs($owner)->get(route('sales', ['range' => 'today']))
            ->assertSee('TXN-TODAY')->assertDontSee('TXN-OLD');
        $this->actingAs($owner)->get(route('sales', ['range' => 'month']))
            ->assertSee('TXN-TODAY')->assertDontSee('TXN-OLD');
        $this->actingAs($owner)->get(route('sales', ['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-01']))
            ->assertSee('TXN-OLD')->assertDontSee('TXN-TODAY');
        $this->actingAs($owner)->get(route('sales', ['q' => 'Michael']))
            ->assertSee('TXN-TODAY')->assertDontSee('TXN-OLD');
        $this->actingAs($owner)->get(route('sales', ['q' => 'Leather']))
            ->assertSee('TXN-OLD')->assertDontSee('TXN-TODAY');
        $this->actingAs($owner)->get(route('sales', ['q' => '%']))
            ->assertDontSee('TXN-TODAY')->assertDontSee('TXN-OLD');
    }

    public function test_sales_cards_show_real_figures_and_invalid_filters_fall_back(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $jacket = $this->makeProduct($owner, 'Denim Jacket');
        $this->makeSale($owner, $jacket, 'TXN-A', '2026-12-10 01:00:00', 2);
        $this->makeSale($owner, $jacket, 'TXN-B', '2026-11-01 02:00:00', 1);

        $response = $this->actingAs($owner)->get(route('sales'));
        $response->assertViewHas('todayTotal', 200.0)->assertViewHas('filteredCount', 2)->assertViewHas('averageSale', 150.0);

        $this->actingAs($owner)->get(route('sales', ['range' => 'bogus']))
            ->assertSee('Showing unfiltered results')->assertSee('TXN-A')->assertSee('TXN-B');
    }

    public function test_cashier_management_filters_by_status_and_search(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $this->makeUser('cashier', 'Warren Corre', 'warren@example.test');
        $this->makeUser('cashier', 'Michael Salvado', 'michael@example.test', 'inactive');

        $this->actingAs($owner)->get(route('cashiers.index', ['status' => 'active']))
            ->assertSee('Warren Corre')->assertDontSee('Michael Salvado');
        $this->actingAs($owner)->get(route('cashiers.index', ['status' => 'inactive']))
            ->assertSee('Michael Salvado')->assertDontSee('Warren Corre');
        $this->actingAs($owner)->get(route('cashiers.index', ['q' => 'michael@']))
            ->assertSee('Michael Salvado')->assertDontSee('Warren Corre');
        $this->actingAs($owner)->get(route('cashiers.index', ['status' => 'bogus']))
            ->assertSee('Showing unfiltered results')->assertSee('Warren Corre')->assertSee('Michael Salvado');
        $this->actingAs($owner)->get(route('cashiers.index', ['status' => 'inactive']))
            ->assertViewHas('totalCount', 2)->assertViewHas('activeCount', 1);
    }

    public function test_inventory_report_shows_period_sold_quantity_and_out_of_stock_status(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $jacket = $this->makeProduct($owner, 'Denim Jacket', 7);
        $belt = $this->makeProduct($owner, 'Leather Belt', 0);
        $this->makeSale($owner, $jacket, 'TXN-1', '2026-12-10 01:00:00', 3);
        $this->makeSale($owner, $jacket, 'TXN-2', '2026-11-01 02:00:00', 5);

        $daily = app(ReportService::class)->soldQuantities('daily', CarbonImmutable::parse('2026-12-10', 'Asia/Manila'));
        $monthly = app(ReportService::class)->soldQuantities('monthly', CarbonImmutable::parse('2026-12-10', 'Asia/Manila'));
        $this->assertSame([$jacket->id => 3], $daily);
        $this->assertSame([$jacket->id => 3], $monthly);

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'daily', 'date' => '2026-12-10']))
            ->assertOk()->assertSee('Sold qty. (Daily)')->assertSee('Out of stock');
        $this->assertArrayNotHasKey($belt->id, $daily);
    }

    public function test_daily_trend_shows_the_seven_days_ending_on_the_selected_manila_date(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $jacket = $this->makeProduct($owner, 'Denim Jacket');
        $this->makeSale($owner, $jacket, 'TXN-D1', '2026-12-09 17:00:00', 2);
        $this->makeSale($owner, $jacket, 'TXN-D2', '2026-12-05 02:00:00', 1);
        $this->makeSale($owner, $jacket, 'TXN-OUT', '2026-11-20 02:00:00', 1);

        $series = app(ReportService::class)->trailingDaysSeries(CarbonImmutable::parse('2026-12-10', 'Asia/Manila'));

        $this->assertSame(['Dec 4', 'Dec 5', 'Dec 6', 'Dec 7', 'Dec 8', 'Dec 9', 'Dec 10'], $series['labels']);
        $this->assertSame([0.0, 100.0, 0.0, 0.0, 0.0, 0.0, 200.0], $series['totals']);
    }

    public function test_exports_follow_the_selected_period_and_include_sold_quantity(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $jacket = $this->makeProduct($owner, 'Denim Jacket', 7);
        $this->makeSale($owner, $jacket, 'TXN-1', '2026-12-10 01:00:00', 3);

        $pdf = $this->actingAs($owner)->get(route('reports.sales.export', ['period' => 'weekly', 'date' => '2026-12-10', 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringContainsString('sales-report-weekly-2026-12-10.pdf', $pdf->headers->get('content-disposition'));

        $all = $this->actingAs($owner)->get(route('reports.sales.export', ['date' => '2026-12-10', 'format' => 'pdf']));
        $this->assertStringContainsString('sales-report-all-periods-2026-12-10.pdf', $all->headers->get('content-disposition'));

        $this->actingAs($owner)->get(route('reports.sales.export', ['period' => 'hourly', 'format' => 'pdf']))
            ->assertSessionHasErrors('period');

        $inventory = $this->actingAs($owner)->get(route('reports.inventory.export', ['period' => 'daily', 'date' => '2026-12-10', 'format' => 'excel']));
        $inventory->assertOk();
        $sheet = IOFactory::load($inventory->baseResponse->getFile()->getPathname())->getSheetByName('All active products');
        $rows = $sheet->toArray(null, true, false);
        $sold = array_search('Sold', $rows[4], true);
        $this->assertIsInt($sold);
        $this->assertStringContainsString('Sold covers Dec 10, 2026.', $rows[2][0]);
        $this->assertSame(3, array_column(array_slice($rows, 5), $sold, 1)['Denim Jacket']);
    }

    public function test_dashboard_shows_week_product_and_unpaid_split_figures(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $recent = $this->makeProduct($owner, 'Recent Tee', 5);
        $old = $this->makeProduct($owner, 'Old Tee', 0);
        $recent->update(['collection_date' => '2026-12-01']);
        $old->update(['collection_date' => '2026-08-01']);
        $archived = $this->makeProduct($owner, 'Archived Tee', 3);
        $archived->update(['status' => 'archived']);
        $archived->delete();
        $this->makeSale($owner, $recent, 'TXN-W1', '2026-12-08 02:00:00', 2);
        $this->makeSale($owner, $recent, 'TXN-OLD', '2026-11-20 02:00:00', 1);

        $service = app(DashboardService::class);
        $this->assertSame(['total' => 200.0, 'count' => 1], $service->weekStats());
        $this->assertSame(['new_arrivals' => 1, 'available' => 1, 'out_of_stock' => 1, 'archived' => 1], $service->productStats());
        $this->assertSame(0, $service->unpaidSummary()['online_count']);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()->assertSee('Sales Summary')->assertSee('Inventory Status')
            ->assertSee('New Arrivals')->assertSee('Walk-in Orders')->assertSee('Maanyag daily note');
    }

    public function test_profile_shows_address_and_logout_and_the_ask_bar_prefills_the_assistant(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $owner->update(['address' => 'Progreso, Alicia, Bohol']);
        $cashier = $this->makeUser('cashier', 'Cash One', 'c@example.test');

        $this->actingAs($owner)->get(route('profile.show'))
            ->assertSee('Progreso, Alicia, Bohol')->assertSee('Logout');

        $this->actingAs($owner)->get(route('assistant.index', ['draft' => 'Summarize <b>inventory</b>']))
            ->assertOk()->assertSee('Summarize &lt;b&gt;inventory&lt;/b&gt;', false);

        $this->actingAs($cashier)->get(route('sales.create'))->assertOk()->assertDontSee('id="ask-maanyag"', false);
    }

    public function test_owner_tables_label_every_cell_for_the_phone_card_layout(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $product = $this->makeProduct($owner, 'Label Tee', 4);
        $this->makeSale($owner, $product, 'TXN-LBL', '2026-12-08 02:00:00', 1);
        $this->makeUser('cashier', 'Cash Label', 'cl@example.test');

        foreach (['products.index', 'sales', 'cashiers.index'] as $routeName) {
            $this->actingAs($owner)->get(route($routeName))
                ->assertOk()
                ->assertSee('stack-table', false)
                ->assertSee('data-label="', false);
        }
    }

    public function test_owner_pages_use_stat_cards_and_keep_icon_actions_labelled(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o2@example.test');
        $this->makeProduct($owner, 'Icon Tee', 4);

        $this->actingAs($owner)->get(route('products.index'))
            ->assertOk()
            ->assertSee('Products above their low-stock alert')
            ->assertSee('aria-label="Edit Icon Tee"', false)
            ->assertSee('aria-label="Adjust stock Icon Tee"', false)
            ->assertSee('aria-label="Move to Archive Icon Tee"', false)
            ->assertSeeInOrder(['aria-label="Edit Icon Tee"', 'aria-label="Adjust stock Icon Tee"', 'aria-label="Move to Archive Icon Tee"'], false);

        $this->actingAs($owner)->get(route('products.archive.index'))->assertOk();
        $this->actingAs($owner)->get(route('cashiers.index'))->assertOk()->assertSee('Cashiers able to log in');
    }

    public function test_every_owner_page_renders_and_new_sale_exposes_prices_for_the_live_total(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner Smoke', 'smoke@example.test');
        $product = $this->makeProduct($owner, 'Smoke Tee', 6);
        $cashier = $this->makeUser('cashier', 'Cash Smoke', 'cs@example.test');

        $routes = [
            route('dashboard'),
            route('products.index'),
            route('products.create'),
            route('products.edit', $product),
            route('products.adjustments.create', $product),
            route('products.archive.index'),
            route('categories.index'),
            route('sales'),
            route('sales.create'),
            route('unpaid.index'),
            route('unpaid.create'),
            route('reports.index'),
            route('cashiers.index'),
            route('cashiers.create'),
            route('cashiers.edit', $cashier),
            route('profile.show'),
            route('profile.edit'),
        ];

        foreach ($routes as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }

        foreach ([route('sales.create'), route('receipts.index'), route('profile.show')] as $url) {
            $this->actingAs($cashier)->get($url)->assertOk();
        }
        $this->actingAs($cashier)->get(route('sales'))->assertForbidden();

        $this->actingAs($owner)->get(route('sales.create'))
            ->assertSee('data-price="', false)
            ->assertSee('data-stock="6"', false)
            ->assertSee('data-summary-total', false);

        $this->actingAs($owner)->get(route('unpaid.create'))
            ->assertSee('data-summary-balance', false)
            ->assertSee('data-price="', false);

        $this->actingAs($owner)->get(route('products.adjustments.create', $product))
            ->assertSee('data-stock-preview', false)
            ->assertSee('data-current-stock="6"', false);
    }

    public function test_receipt_generation_opens_without_a_transaction_id_and_previews_the_latest_paid_sale(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner Rcpt', 'or@example.test');
        $cashier = $this->makeUser('cashier', 'Cash Rcpt', 'cr@example.test');

        $this->actingAs($cashier)->get(route('receipts.index'))->assertOk();

        $product = $this->makeProduct($owner, 'Receipt Tee', 5);
        $this->makeSale($cashier, $product, 'TXN-RCPT-1', '2026-12-08 02:00:00', 1);

        $this->actingAs($cashier)->get(route('receipts.index'))
            ->assertOk()
            ->assertSee('TXN-RCPT-1');
    }

    public function test_validation_errors_are_passed_to_the_page_for_inline_field_messages(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->from(route('products.create'))
            ->post(route('products.store'), [])
            ->assertRedirect(route('products.create'));

        $this->actingAs($owner)->withSession(['errors' => new ViewErrorBag])->get(route('products.create'))->assertOk();

        $this->actingAs($owner)->get(route('products.create'))
            ->assertOk()
            ->assertDontSee('window.maanyagFormErrors', false);

        $response = $this->actingAs($owner)->followingRedirects()->from(route('products.create'))
            ->post(route('products.store'), []);

        $response->assertOk()->assertSee('window.maanyagFormErrors', false);
    }

    public function test_dashboard_shows_maanyag_daily_note_with_attention_links(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-maanyag-note', false)
            ->assertSee('Stock and balances look healthy right now.');

        $this->makeProduct($owner, 'Empty Rack Tee', 0);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 out of stock')
            ->assertSee(route('products.index', ['status' => 'out_of_stock']), false);
    }

    public function test_dashboard_maanyag_buddy_offers_quick_questions_that_ask_the_assistant(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-ask-buddy', false)
            ->assertSee('aria-controls="ask-menu"', false)
            ->assertSee('Ask Maanyag a quick question')
            ->assertSee(e(route('assistant.index', ['draft' => 'List low-stock products', 'ask' => 1])), false)
            ->assertSee('Open the full chat')
            ->assertSee('ask-face-sleep', false);
    }

    public function test_maanyag_quick_questions_put_the_most_urgent_store_issue_first(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Suggested · No sales yet today')
            ->assertSeeInOrder(['How are sales this month?', 'What happened in the store today?', 'What is running low?']);

        $this->makeProduct($owner, 'Empty Rack Tee', 0);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Suggested · 1 item needs restocking')
            ->assertSeeInOrder(['What is running low?', 'How are sales this month?', 'What happened in the store today?'])
            ->assertDontSee('No sales yet today');
    }

    public function test_maanyag_full_entrance_plays_once_per_login(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-entrance="full"', false);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-entrance="greet"', false);

        $this->flushSession();

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-entrance="full"', false);
    }

    public function test_status_toast_shows_maanyag_and_a_countdown_bar(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->withSession(['status' => 'Product saved.'])->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Product saved.')
            ->assertSee('data-toast-progress', false)
            ->assertSee('data-mood="happy"', false);
    }

    public function test_quick_jump_palette_is_no_longer_rendered(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $cashier = $this->makeUser('cashier', 'Cash One', 'c@example.test');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('id="command-palette-data"', false);

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertOk()
            ->assertDontSee('id="command-palette-data"', false);
    }

    public function test_validation_messages_use_plain_field_names(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $this->actingAs($owner)->from(route('products.create'))
            ->post(route('products.store'), [])
            ->assertSessionHasErrors([
                'category_id' => 'The category field is required.',
                'low_stock_threshold' => 'The low-stock alert field is required.',
            ]);

        $this->actingAs($owner)->from(route('unpaid.create'))
            ->post(route('unpaid.store'), [
                'sale_type' => 'walk_in',
                'products' => [['product_id' => '', 'quantity' => 0]],
                'customer_name' => 'Ana',
                'amount_paid' => 0,
            ])
            ->assertSessionHasErrors([
                'products.0.product_id' => 'The product field is required.',
                'products.0.quantity' => 'The quantity field must be at least 1.',
                'customer_contact' => 'The contact number field is required.',
            ]);
    }

    public function test_reports_list_the_most_sold_products_of_the_period_in_order(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $slower = $this->makeProduct($owner, 'Ranked Tee', 9);
        $faster = $this->makeProduct($owner, 'Ranked Skirt', 9);
        $unsold = $this->makeProduct($owner, 'Unsold Coat', 9);
        $this->makeSale($owner, $slower, 'TXN-RANK-1', '2026-12-08 02:00:00', 1);
        $this->makeSale($owner, $faster, 'TXN-RANK-2', '2026-12-08 03:00:00', 3);

        $response = $this->actingAs($owner)->get(route('reports.index', ['period' => 'daily', 'date' => '2026-12-08']))
            ->assertOk()->assertSeeInOrder(['Most units sold', '1. Ranked Skirt', '2. Ranked Tee']);
        $this->assertNotContains($unsold->id, $response['topSold']->pluck('id'));

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'daily', 'date' => '2026-12-09']))
            ->assertOk()->assertSee('Nothing sold in this period yet.');
    }

    public function test_sales_receipt_preview_uses_a_native_dialog(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $product = $this->makeProduct($owner, 'Dialog Tee', 4);
        $this->makeSale($owner, $product, 'TXN-DLG', '2026-12-08 02:00:00', 1);

        $this->actingAs($owner)->get(route('sales'))
            ->assertOk()
            ->assertSee('<dialog', false)
            ->assertSee('data-receipt-modal', false);
    }

    public function test_sidebar_maanyag_suggests_a_question_that_fits_the_current_page(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $this->travelTo(CarbonImmutable::parse('2026-12-10 19:30:00', 'Asia/Manila'));

        $pages = [
            route('products.index') => ['List low-stock products', 'Want me to check what needs restocking?'],
            route('sales') => ['Show me sales for this month', 'Curious how this month is going?'],
            route('unpaid.index') => ['How much is still unpaid?', 'Want the unpaid total in one line?'],
            route('reports.index') => ['List best-selling products', 'Want to see what sells best?'],
            route('cashiers.index') => ['What happened in the store today?', 'Want a quick look at today?'],
        ];

        foreach ($pages as $page => [$question, $nudge]) {
            $this->actingAs($owner)->get($page)
                ->assertOk()
                ->assertSee('data-maanyag-sidebar', false)
                ->assertSee(e(route('assistant.index', ['draft' => $question, 'ask' => 1])), false)
                ->assertSee('Good evening!')
                ->assertSee($nudge);
        }

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-maanyag-sidebar', false)
            ->assertSee('Ask me about sales, stock, or unpaid balances.')
            ->assertSee('data-maanyag-slot="center"', false)
            ->assertDontSee('data-maanyag-hint', false);

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertOk()
            ->assertSee('Chatting now')
            ->assertSee('data-maanyag-slot="center"', false)
            ->assertSee('maanyag-card--active', false)
            ->assertSee('maanyag-chatting', false)
            ->assertDontSee('data-maanyag-nudge', false)
            ->assertDontSee('data-maanyag-hint', false);
    }

    public function test_sidebar_highlights_only_the_current_page_with_the_sliding_pill(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');

        $dashboard = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $html = $dashboard->getContent();

        $this->assertSame(1, substr_count($html, 'data-nav-pill'));
        $this->assertSame(1, preg_match('/class="[^"]* transition text-rose-700"\s+href="'.preg_quote(route('dashboard'), '/').'"\s+data-tip="Dashboard"\s+aria-current="page"/', $html));
        $this->assertStringNotContainsString('transitiontext-', $html);
        $this->assertStringNotContainsString('transitionbg-', $html);
        $dashboard->assertSee(', Owner!</p>', false)
            ->assertSee('data-maanyag-line="Good', false)
            ->assertSee('type="speculationrules"', false);

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertOk()
            ->assertDontSee('data-nav-pill', false)
            ->assertDontSee('maanyag-speaking', false);
    }

    public function test_phones_list_products_categories_and_archive_as_rows_with_action_sheets(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $low = $this->makeProduct($owner, 'Low Tee', 1);
        $gone = $this->makeProduct($owner, 'Gone Tee', 0);
        $archived = $this->makeProduct($owner, 'Old Tee', 3);
        $archived->delete();

        $this->actingAs($owner)->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('data-bar-action', false)
            ->assertSee('aria-label="Stock summary"', false)
            ->assertSeeInOrder([
                'popovertarget="product-sheet-'.$low->id.'"',
                '1 left',
                'id="product-sheet-'.$low->id.'" popover',
                e(route('products.adjustments.create', $low)),
            ], false)
            ->assertSeeInOrder(['popovertarget="product-sheet-'.$gone->id.'"', 'Out<span class="sr-only">, out of stock</span>'], false);

        $this->actingAs($owner)->get(route('categories.index'))
            ->assertOk()
            ->assertSee('popovertarget="category-sheet-'.$low->category_id.'"', false)
            ->assertSee('id="sheet_category_name_'.$low->category_id.'"', false);

        $this->actingAs($owner)->get(route('products.archive.index'))
            ->assertOk()
            ->assertSee('popovertarget="archive-sheet-'.$archived->id.'"', false)
            ->assertSee(e(route('products.restore', $archived->id)), false);
    }

    public function test_phones_list_sales_and_unpaid_sales_as_rows_that_open_the_same_windows(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $cashier = $this->makeUser('cashier', 'Cash One', 'c@example.test');
        $sale = $this->makeSale($owner, $this->makeProduct($owner, 'Paid Tee', 5), 'TXN-PAID', '2026-12-08 02:00:00');
        $owed = $this->makeSale($owner, $this->makeProduct($owner, 'Owed Tee', 5), 'TXN-OWED', '2026-12-08 03:00:00');
        $owed->update(['payment_status' => 'unpaid', 'customer_name' => 'Fictional Buyer']);
        UnpaidPayment::query()->create([
            'transaction_id' => $owed->id, 'amount_paid' => '0.00', 'balance' => '100.00',
            'payment_date' => null, 'status' => 'pending', 'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner)->get(route('sales'))
            ->assertOk()
            ->assertSee('aria-label="Sales summary"', false)
            ->assertSeeInOrder([
                'popovertarget="sale-sheet-'.$sale->id.'"',
                'id="sale-sheet-'.$sale->id.'" popover',
                'data-receipt-download="'.e(route('receipts.download', $sale)).'"',
            ], false)
            ->assertSee('sheet-dialog', false);

        $this->actingAs($owner)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'data-press-for="unpaid-update-'.$owed->id.'"',
                'Fictional Buyer',
                'of ₱100.00',
                'id="unpaid-update-'.$owed->id.'"',
            ], false);

        $this->actingAs($cashier)->get(route('unpaid.index'))
            ->assertOk()
            ->assertSee('data-press-for="unpaid-update-'.$owed->id.'"', false)
            ->assertDontSee('Fictional Buyer');
    }

    public function test_phones_list_cashiers_and_report_tables_as_rows(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $inactive = $this->makeUser('cashier', 'Resting Cashier', 'rest@example.test', 'inactive');
        $this->makeProduct($owner, 'Report Tee', 1);

        $this->actingAs($owner)->get(route('cashiers.index'))
            ->assertOk()
            ->assertSee('aria-label="Cashier summary"', false)
            ->assertSeeInOrder([
                'popovertarget="cashier-sheet-'.$inactive->id.'"',
                'id="cashier-sheet-'.$inactive->id.'" popover',
                e(route('cashiers.destroy', $inactive)),
            ], false);

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'monthly']))
            ->assertOk()
            ->assertSeeInOrder(['aria-label="All active products"', 'Report Tee', '1 left'], false);
    }

    public function test_long_phone_forms_get_a_submit_bar_and_the_assistant_a_short_bar_title(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $product = $this->makeProduct($owner, 'Form Tee', 4);

        $this->actingAs($owner)->get(route('products.create'))
            ->assertOk()
            ->assertSee('data-primary-save', false)
            ->assertSee('data-phone-submit="[data-primary-save]"', false);

        $this->actingAs($owner)->get(route('products.adjustments.create', $product))
            ->assertOk()
            ->assertSee('data-phone-submit="[data-primary-save]"', false);

        $this->actingAs($owner)->get(route('sales.create'))
            ->assertOk()
            ->assertSeeInOrder(['data-phone-submit="[data-record-sale]"', 'data-phone-submit-total="[data-summary-total]"'], false);

        $this->actingAs($owner)->get(route('unpaid.create'))
            ->assertOk()
            ->assertSee('data-phone-submit-total="[data-summary-balance]"', false);

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertOk()
            ->assertSee('Your smart assistant, <span class="text-rose-600">Maanyag</span></span>', false)
            ->assertSeeInOrder([
                'id="assistant-chats"',
                'popovertarget="assistant-chats" popovertargetaction="hide" aria-label="Close chats"',
                'popovertarget="assistant-chats" aria-label="Chats"',
            ], false);

        $this->actingAs($owner)->get(route('sales.create'))
            ->assertOk()
            ->assertSee('max-sm:w-full sm:flex sm:gap-3', false);
    }

    public function test_cashiers_reach_receipts_from_their_sales_page_instead_of_the_menu(): void
    {
        $cashier = $this->makeUser('cashier', 'Cash One', 'c@example.test');

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertOk()
            ->assertDontSee('data-tip="Receipt Generation"', false)
            ->assertSee('href="'.route('receipts.index').'"', false);

        $this->actingAs($cashier)->get(route('receipts.index'))
            ->assertOk()
            ->assertSee('aria-label="Back to sales"', false)
            ->assertSeeInOrder(['href="'.route('sales.create').'" data-tip="Sales"', 'aria-current="page"', 'Unpaid sales'], false);
    }

    public function test_owner_sidebar_shows_attention_badges(): void
    {
        $owner = $this->makeUser('store_owner', 'Owner One', 'o@example.test');
        $cashier = $this->makeUser('cashier', 'Cashier One', 'c@example.test');

        $this->actingAs($owner)->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('data-nav-badge', false);

        $this->makeProduct($owner, 'Healthy Tee', 10);
        $this->makeProduct($owner, 'Low Tee', 1);
        $this->makeProduct($owner, 'Gone Tee', 0);
        $sale = $this->makeSale($owner, $this->makeProduct($owner, 'Owed Tee', 5), 'TXN-OWED', '2026-12-08 02:00:00');
        $sale->update(['payment_status' => 'unpaid']);
        UnpaidPayment::query()->create([
            'transaction_id' => $sale->id, 'amount_paid' => '0.00', 'balance' => '100.00',
            'payment_date' => null, 'status' => 'pending', 'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner)->get(route('products.index'))
            ->assertOk()
            ->assertSee('2 products low or out of stock')
            ->assertSee('1 unpaid balance')
            ->assertSee('bg-rose-600 text-white', false);

        foreach (range(1, 8) as $number) {
            $this->makeProduct($owner, 'Empty Tee '.$number, 0);
        }

        $this->actingAs($owner)->get(route('products.index'))
            ->assertOk()
            ->assertSee('10 products low or out of stock')
            ->assertSee('>9+<span', false);

        $this->actingAs($cashier)->get(route('sales.create'))
            ->assertOk()
            ->assertDontSee('data-nav-badge', false);
    }
}
