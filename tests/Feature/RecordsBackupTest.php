<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\StoreActivity;
use App\Models\UnpaidPayment;
use App\Models\User;
use App\Services\RecordsBackupService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RecordsBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'Asia/Manila'));
        $this->owner = $this->createUser('store_owner', 'owner@example.test');
        $category = Category::query()->create(['category_name' => 'Synthetic tops', 'status' => 'active']);
        $this->product = Product::query()->create([
            'product_code' => 'SYN-1', 'category_id' => $category->id, 'product_name' => '=1+1 shirt', 'description' => 'Synthetic', 'image' => '', 'price' => 100,
            'quantity' => 50, 'low_stock_threshold' => 1, 'status' => 'active', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
    }

    public function test_the_report_holds_one_philippine_month_and_leaves_cancelled_sales_out_of_the_totals(): void
    {
        $this->sale('WM-FIRST', '2026-11-01 00:00', 200);
        $this->sale('WM-LAST', '2026-11-30 23:59', 300, ['customer_name' => 'Synthetic Buyer', 'sale_type' => 'online', 'online_platform' => 'Shopee']);
        $this->sale('WM-BEFORE', '2026-10-31 23:59', 999);
        $this->sale('WM-AFTER', '2026-12-01 00:00', 999);
        $cancelled = $this->sale('WM-CANCELLED', '2026-11-10 09:00', 500, ['payment_status' => 'cancelled']);
        $this->unpaid($cancelled, 'cancelled', 0, 500, ['cancel_reason' => 'returned_to_sender', 'cancelled_at' => now(), 'cancelled_by' => $this->owner->id]);
        $pending = $this->sale('WM-PENDING', '2026-11-12 09:00', 400, ['payment_status' => 'partially_paid']);
        $payment = $this->unpaid($pending, 'pending', 150, 250);
        $payment->entries()->create(['amount' => 100, 'balance_after' => 300, 'entry_type' => 'initial', 'recorded_by' => $this->owner->id, 'created_at' => CarbonImmutable::parse('2026-11-12 09:00', 'Asia/Manila')->utc()]);
        $payment->entries()->create(['amount' => 50, 'balance_after' => 250, 'entry_type' => 'payment', 'recorded_by' => $this->owner->id, 'created_at' => CarbonImmutable::parse('2026-12-02 09:00', 'Asia/Manila')->utc()]);
        $this->product->delete();

        $report = $this->report('2026-11');
        [$sales, $items, $payments, , $customers] = $report['sections'];

        $this->assertSame(['WM-FIRST', 'WM-CANCELLED', 'WM-PENDING', 'WM-LAST'], array_map(fn (array $row): string => $row[0][0], $sales['rows']));
        $this->assertSame(['Paid', 'Cancelled: returned to sender', 'Partly paid', 'Paid'], array_map(fn (array $row): string => $row[3][0], $sales['rows']));
        $this->assertSame('Nov 30, 2026 11:59 PM', $sales['rows'][3][1][0]);
        $this->assertSame('Shopee', $sales['rows'][3][2][0]);
        $this->assertSame(900.0, $sales['total'][5][0]);
        $this->assertSame(['=1+1 shirt', '=1+1 shirt (cancelled sale)', '=1+1 shirt', '=1+1 shirt'], array_map(fn (array $row): string => $row[1][0], $items['rows']));
        $this->assertSame(900.0, $items['total'][4][0]);
        $this->assertSame(3, $items['total'][2][0]);
        $this->assertCount(1, $payments['rows']);
        $this->assertSame(100.0, $payments['total'][4][0]);
        $this->assertSame([['WM-LAST', 'Synthetic Buyer', '-', '-']], array_map(fn (array $row): array => array_column($row, 0), $customers['rows']));
        $this->assertSame('3 sales worth ₱900.00, not counting 1 cancelled.', $report['points'][0]);
        $this->assertSame('₱250.00 of it was still unpaid when this file was made.', $report['points'][1]);

        $december = $this->report('2026-12');
        $this->assertSame(50.0, $december['sections'][2]['total'][4][0]);
        $this->assertStringContainsString('not over yet', implode(' ', $december['points']));
    }

    public function test_the_owner_downloads_both_formats_and_no_record_changes(): void
    {
        $this->sale('WM-ONE', '2026-11-05 09:00', 200, ['customer_name' => '=HYPERLINK("x")', 'delivery_address' => str_repeat('Synthetic street ', 14)]);
        $before = SalesTransaction::query()->get()->toArray();

        $excel = $this->download('2026-11', 'excel')->assertOk()->assertDownload('records-backup-2026-11.xlsx');
        $this->assertStringContainsString('no-store', (string) $excel->headers->get('Cache-Control'));
        $workbook = IOFactory::load($excel->baseResponse->getFile()->getPathname());
        $this->assertSame(['Main points', 'Sales', 'Items sold', 'Unpaid sale payments', 'Refunds', 'Customers'], $workbook->getSheetNames());
        $this->assertSame('=HYPERLINK("x")', $workbook->getSheetByName('Customers')->getCell('B6')->getValue());
        $this->assertSame('s', $workbook->getSheetByName('Customers')->getCell('B6')->getDataType());
        $this->assertEquals(200, $workbook->getSheetByName('Sales')->getCell('F7')->getValue());

        $pdf = $this->download('2026-11', 'pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame($before, SalesTransaction::query()->get()->toArray());
        $this->assertSame([202611, 202611], StoreActivity::query()->where('event_type', RecordsBackupService::DOWNLOADED)->pluck('subject_id')->all());
    }

    public function test_only_an_owner_may_download_and_only_real_months(): void
    {
        $this->sale('WM-ONE', '2026-11-05 09:00', 200);
        $this->post(route('profile.settings.backup'), ['month' => '2026-11', 'format' => 'excel'])->assertRedirect(route('login'));
        $this->actingAs($this->createUser('cashier', 'cashier@example.test'))
            ->post(route('profile.settings.backup'), ['month' => '2026-11', 'format' => 'excel'])->assertForbidden();
        $this->get(route('profile.settings.edit'))->assertOk()->assertDontSee('Records backup')->assertDontSee('Clear customer details');

        foreach (['2026-10', '2027-01', '2026-13', 'all'] as $month) {
            $this->download($month, 'excel')->assertSessionHasErrors('month');
        }

        $this->download('2026-11', 'csv')->assertSessionHasErrors('format');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_settings_reminds_until_last_month_is_downloaded_after_it_ended(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('profile.settings.edit'))->assertOk()->assertDontSee('is not downloaded yet');

        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Asia/Manila'));
        $this->sale('WM-ONE', '2026-11-05 09:00', 200);
        $this->download('2026-11', 'excel')->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:05', 'Asia/Manila'));
        $this->get(route('profile.settings.edit'))->assertSee('November 2026 is not downloaded yet.')
            ->assertSeeInOrder(['December 2026', '<option value="2026-11" selected', 'November 2026'], false);

        $this->download('2026-11', 'excel')->assertOk();
        $this->get(route('profile.settings.edit'))->assertDontSee('is not downloaded yet');
    }

    public function test_a_month_too_long_for_a_pdf_points_to_excel(): void
    {
        $sale = $this->sale('WM-LONG', '2026-11-05 09:00', 200);
        SalesTransactionItem::query()->insert(array_fill(0, 1000, ['transaction_id' => $sale->id, 'product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1, 'subtotal' => 1]));

        $this->from(route('profile.settings.edit'))->download('2026-11', 'pdf')->assertRedirect(route('profile.settings.edit'))
            ->assertSessionHasErrors(['month' => 'November 2026 has too many records for a PDF. Use Excel for this month.']);
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
        $this->download('2026-11', 'excel')->assertOk();
    }

    public function test_an_empty_month_still_gives_a_file(): void
    {
        $this->download('2026-12', 'pdf')->assertOk();
        $this->assertSame('0 sales worth ₱0.00.', $this->report('2026-12')['points'][0]);
    }

    /** @return array<string, mixed> */
    private function report(string $month): array
    {
        return app(RecordsBackupService::class)->report(CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Manila'));
    }

    private function download(string $month, string $format): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('profile.settings.backup'), ['month' => $month, 'format' => $format]);
    }

    /** @param array<string, mixed> $details */
    private function sale(string $number, string $manilaTime, float $total, array $details = []): SalesTransaction
    {
        $sale = SalesTransaction::query()->create([
            'transaction_no' => $number, 'sale_type' => 'walk_in', 'online_platform' => '', 'total_amount' => $total, 'payment_status' => 'paid',
            'recorded_by' => $this->owner->id, 'transaction_date' => CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc(), ...$details,
        ]);
        $sale->items()->create(['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => $total, 'subtotal' => $total]);

        return $sale;
    }

    /** @param array<string, mixed> $details */
    private function unpaid(SalesTransaction $sale, string $status, float $paid, float $balance, array $details = []): UnpaidPayment
    {
        return UnpaidPayment::query()->create(['transaction_id' => $sale->id, 'amount_paid' => $paid, 'balance' => $balance, 'status' => $status, 'updated_by' => $this->owner->id, ...$details]);
    }

    private function createUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
