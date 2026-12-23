<?php

namespace Tests\Feature;

use App\Exports\InventoryReportExport;
use App\Models\AssistantDailySnapshot;
use App\Models\Category;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\AssistantContextService;
use App\Services\AssistantCurrentActivityService;
use App\Services\AssistantDailySnapshotService;
use App\Services\ReportChartImage;
use App\Services\ReportPdf;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;
use ZipArchive;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_inventory_pdf_requires_a_complete_recorded_day_and_a_signed_owner_link(): void
    {
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-11-30 14:00:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00', 'Asia/Manila'));
        app(AssistantDailySnapshotService::class)->captureDay('2026-12-01', 'manual');
        $arguments = [
            'format' => 'pdf', 'sections' => 'inventory_totals,active_products',
            'as_of' => '2026-12-01', 'date' => '2026-12-03', 'owner' => $owner->id,
        ];
        $url = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), $arguments, absolute: false);

        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(str_replace('2026-12-01', '2026-12-02', $url))->assertForbidden();

        $beforeHistory = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
            ...$arguments, 'as_of' => '2026-11-30',
        ], absolute: false);
        $this->get($beforeHistory)->assertUnprocessable();
    }

    public function test_historical_inventory_pdf_is_rejected_when_the_snapshot_is_stale_or_tampered(): void
    {
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-11-30 14:00:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00', 'Asia/Manila'));
        app(AssistantDailySnapshotService::class)->captureDay('2026-12-01', 'manual');
        $url = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
            'format' => 'pdf', 'sections' => 'inventory_totals,active_products',
            'as_of' => '2026-12-01', 'date' => '2026-12-03', 'owner' => $owner->id,
        ], absolute: false);

        $snapshot = AssistantDailySnapshot::query()->firstOrFail();
        $snapshot->forceFill(['status' => 'stale', 'stale_reason' => 'Synthetic stale snapshot.'])->save();
        $this->actingAs($owner)->get($url)->assertUnprocessable();

        $snapshot->forceFill([
            'status' => 'final', 'stale_reason' => null, 'stale_detected_at' => null,
            'inventory_total_units' => (int) $snapshot->inventory_total_units + 3,
        ])->save();
        $this->actingAs($owner)->get($url)->assertUnprocessable();

        $this->assertSame('stale', AssistantDailySnapshot::query()->firstOrFail()->status);
        $this->assertNotNull(AssistantDailySnapshot::query()->firstOrFail()->stale_reason);
    }

    public function test_maanyag_custom_report_is_signed_owner_only_and_streams_a_local_pdf(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $url = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
            'format' => 'pdf', 'sections' => 'inventory_totals,active_products,low_stock,collection_dates',
            'date' => '2026-12-02', 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $cashier = User::query()->create([
            'name' => 'Synthetic Cashier', 'email' => 'report-cashier@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000001', 'address' => 'Synthetic address', 'role' => 'cashier',
            'profile_image' => '', 'status' => 'active',
        ]);
        $otherOwner = User::query()->create([
            'name' => 'Other Synthetic Owner', 'email' => 'other-report-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000002', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $this->actingAs($cashier)->get($url)->assertForbidden();
        $this->actingAs($otherOwner)->get($url)->assertForbidden();
        $this->actingAs($owner)->get(str_replace('active_products', 'activity_today', $url))->assertForbidden();
        $this->travel(21)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_maanyag_adjustment_report_requires_a_valid_owner_signed_link(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $url = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
            'format' => 'pdf', 'sections' => 'inventory_totals,stock_adjustments,damaged_adjustments',
            'date' => '2026-12-02', 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->get(str_replace('stock_adjustments', 'active_products', $url))->assertForbidden();
    }

    public function test_maanyag_store_signals_report_is_owner_only_and_rejects_a_tampered_section(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $url = URL::temporarySignedRoute('assistant.report', now()->addMinutes(20), [
            'format' => 'pdf', 'sections' => 'store_signals', 'date' => '2026-12-05', 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->get(str_replace('store_signals', 'active_products', $url))->assertForbidden();
    }

    public function test_assistant_store_overview_pdf_is_signed_owner_only_and_labels_mixed_time_scopes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $date = CarbonImmutable::parse('2026-12-02', 'Asia/Manila');
        $url = URL::temporarySignedRoute('assistant.store.pdf', now()->addMinutes(20), [
            'date' => $date->toDateString(), 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $html = view('reports.exports.store-overview', [
            'date' => $date->toDateString(),
            'context' => app(AssistantContextService::class)->build('daily', $date),
            'activity' => app(AssistantCurrentActivityService::class)->answer($date),
        ])->render();
        $this->assertStringContainsString('Current inventory and unpaid balances', $html);
        $this->assertStringContainsString('All-time best sellers by paid units', $html);
        $this->assertStringContainsString('Scheduled collection dates', $html);
        $this->assertStringContainsString('Recorded activity for Dec 2, 2026', $html);
        $this->assertStringContainsString('not a historical inventory or unpaid-balance report', $html);

        $otherOwner = User::query()->create([
            'name' => 'Other Synthetic Owner', 'email' => 'other-store-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000002', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $this->actingAs($otherOwner)->get($url)->assertForbidden();
        $this->actingAs($owner)->get(str_replace('2026-12-02', '2026-12-01', $url))->assertForbidden();
        $this->travel(21)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_assistant_sales_pdf_is_a_single_period_owner_only_signed_export(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportSale($owner, 'SYN-NOVEMBER', '250.00', '2026-11-15 10:00:00');
        $this->createReportSale($owner, 'SYN-OCTOBER', '750.00', '2026-10-15 10:00:00');
        $url = URL::temporarySignedRoute('assistant.sales.pdf', now()->addMinutes(20), [
            'period' => 'last_month', 'date' => '2026-11-02', 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $cashier = User::query()->create([
            'name' => 'Synthetic Cashier', 'email' => 'cashier@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000001', 'address' => 'Synthetic address', 'role' => 'cashier',
            'profile_image' => '', 'status' => 'active',
        ]);
        $this->actingAs($cashier)->get($url)->assertForbidden();
        $otherOwner = User::query()->create([
            'name' => 'Other Synthetic Owner', 'email' => 'other-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000002', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $this->actingAs($otherOwner)->get($url)->assertForbidden();
        $this->actingAs($owner)->get(str_replace('last_month', 'this_month', $url))->assertForbidden();
        $this->travel(21)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_assistant_sales_pdf_accepts_one_signed_past_calendar_day_and_rejects_invalid_or_changed_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportSale($owner, 'SYN-DECEMBER-ONE', '250.00', '2026-12-01 10:00:00');
        $url = URL::temporarySignedRoute('assistant.sales.pdf', now()->addMinutes(20), [
            'period' => 'specific_date', 'date' => '2026-12-01', 'owner' => $owner->id,
        ], absolute: false);

        $response = $this->actingAs($owner)->get($url);

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->get(str_replace('2026-12-01', '2026-12-02', $url))->assertForbidden();

        $futureUrl = URL::temporarySignedRoute('assistant.sales.pdf', now()->addMinutes(20), [
            'period' => 'specific_date', 'date' => '2026-12-06', 'owner' => $owner->id,
        ], absolute: false);
        $this->get($futureUrl)->assertUnprocessable();
    }

    public function test_owner_sees_recorded_and_unknown_collection_dates_in_the_inventory_report(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'weekly',
            'date' => '2026-11-05',
        ]));

        $response->assertSee('Collection date');
        $response->assertSee('Oct 15, 2026');
        $response->assertSee('Not recorded');
    }

    public function test_owner_sees_actual_product_categories_in_the_inventory_report(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'weekly', 'date' => '2026-11-05']))
            ->assertOk()
            ->assertSee('Pants')
            ->assertDontSee('Uncategorized');
    }

    public function test_daily_report_groups_sales_by_hour_in_the_test_database(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-MORNING', '120.00', '2026-11-14 09:15:00'],
            ['SYN-AFTERNOON', '80.00', '2026-11-14 14:45:00'],
        ] as [$number, $total, $date]) {
            SalesTransaction::query()->create([
                'transaction_no' => $number,
                'sale_type' => 'walk_in',
                'online_platform' => '',
                'total_amount' => $total,
                'payment_status' => 'paid',
                'recorded_by' => $owner->id,
                'transaction_date' => CarbonImmutable::parse($date, 'Asia/Manila')->utc(),
            ]);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'daily', 'date' => '2026-11-14',
        ]));

        $response->assertOk()->assertSee('9:00 AM')->assertSee('2:00 PM')->assertSee('Hour');
        $this->assertSame([
            'transaction_count' => 2, 'total_sales' => 200.0, 'average_sale' => 100.0,
        ], $response['report']['summary']);
        $this->assertSame(120.0, $response['report']['chart']['totals'][9]);
        $this->assertSame(80.0, $response['report']['chart']['totals'][14]);
        $this->assertSame([
            ['label' => '9:00 AM', 'transactions' => 1, 'total' => 120.0],
            ['label' => '2:00 PM', 'transactions' => 1, 'total' => 80.0],
        ], $response['report']['rows']);
    }

    public function test_default_daily_report_uses_the_philippine_date_just_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportSale($owner, 'SYN-PREVIOUS-DAY', '50.00', '2026-12-02 23:30:00');
        $this->createReportSale($owner, 'SYN-CURRENT-DAY', '100.00', '2026-12-03 00:00:00');

        $response = $this->actingAs($owner)->get(route('reports.index'));

        $response->assertOk()
            ->assertSee('Dec 3, 2026')
            ->assertSee('value="2026-12-03"', false)
            ->assertSee('date=2026-12-03&amp;format=excel', false);
        $this->assertSame('2026-12-03', $response['date']);
        $this->assertSame([
            'transaction_count' => 1, 'total_sales' => 100.0, 'average_sale' => 100.0,
        ], $response['report']['summary']);
    }

    public function test_default_sales_export_uses_the_philippine_date_just_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportSale($owner, 'SYN-PREVIOUS-DAY', '50.00', '2026-12-02 23:30:00');
        $this->createReportSale($owner, 'SYN-CURRENT-DAY', '100.00', '2026-12-03 00:00:00');

        $response = $this->actingAs($owner)->get(route('reports.sales.export', ['format' => 'excel']));

        $response->assertOk();
        $this->assertStringContainsString('sales-report-all-periods-2026-12-03.xlsx', $response->headers->get('Content-Disposition'));
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('2026-12-03', $sheet->getCell('B2')->getValue());
        $dailyRow = $this->spreadsheetSectionRow($sheet, 'DAILY');
        $this->assertSame('Dec 3, 2026', $sheet->getCell('B'.$dailyRow)->getValue());
        $this->assertSame(100.0, $sheet->getCell('B'.($dailyRow + 1))->getValue());
    }

    public function test_yearly_report_groups_sales_by_month_in_the_test_database(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-JANUARY', '120.00', '2026-01-15 09:15:00'],
            ['SYN-NOVEMBER', '80.00', '2026-11-14 14:45:00'],
        ] as [$number, $total, $date]) {
            SalesTransaction::query()->create([
                'transaction_no' => $number,
                'sale_type' => 'walk_in',
                'online_platform' => '',
                'total_amount' => $total,
                'payment_status' => 'paid',
                'recorded_by' => $owner->id,
                'transaction_date' => CarbonImmutable::parse($date, 'Asia/Manila')->utc(),
            ]);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'yearly', 'date' => '2026-11-14',
        ]));

        $response->assertOk();
        $this->assertSame(120.0, $response['report']['chart']['totals'][0]);
        $this->assertSame(80.0, $response['report']['chart']['totals'][10]);
        $this->assertSame([
            ['label' => 'Jan', 'transactions' => 1, 'total' => 120.0],
            ['label' => 'Nov', 'transactions' => 1, 'total' => 80.0],
        ], $response['report']['rows']);
    }

    public function test_daily_report_includes_both_day_boundaries_without_neighboring_sales(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-BEFORE', '10.00', '2026-11-13 23:59:59'],
            ['SYN-START', '40.00', '2026-11-14 00:00:00'],
            ['SYN-END', '60.00', '2026-11-14 23:59:59'],
            ['SYN-AFTER', '20.00', '2026-11-15 00:00:00'],
        ] as [$number, $total, $date]) {
            $this->createReportSale($owner, $number, $total, $date);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'daily', 'date' => '2026-11-14',
        ]));

        $response->assertOk();
        $this->assertSame(['transaction_count' => 2, 'total_sales' => 100.0, 'average_sale' => 50.0], $response['report']['summary']);
        $this->assertSame(40.0, $response['report']['chart']['totals'][0]);
        $this->assertSame(60.0, $response['report']['chart']['totals'][23]);
        $this->assertSame(0.0, $response['report']['chart']['totals'][1]);
    }

    public function test_sales_ranges_use_philippine_dates_against_utc_stored_timestamps(): void
    {
        $reportService = app(ReportService::class);
        $reference = CarbonImmutable::parse('2026-11-14 12:00:00', 'Asia/Manila');

        $this->assertSame(
            ['2026-11-13 16:00:00', '2026-11-14 16:00:00'],
            $reportService->salesRangeUtc('daily', $reference),
        );
        $this->assertSame(
            ['2026-10-31 16:00:00', '2026-11-30 16:00:00'],
            $reportService->salesRangeUtc('monthly', $reference),
        );
    }

    public function test_weekly_report_includes_monday_through_sunday_only(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-SUNDAY-BEFORE', '10.00', '2026-11-01 23:59:59'],
            ['SYN-MONDAY', '40.00', '2026-11-02 00:00:00'],
            ['SYN-SUNDAY', '60.00', '2026-11-08 23:59:59'],
            ['SYN-MONDAY-AFTER', '20.00', '2026-11-09 00:00:00'],
        ] as [$number, $total, $date]) {
            $this->createReportSale($owner, $number, $total, $date);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'weekly', 'date' => '2026-11-05',
        ]));

        $response->assertOk();
        $this->assertSame(['transaction_count' => 2, 'total_sales' => 100.0, 'average_sale' => 50.0], $response['report']['summary']);
        $this->assertSame([40.0, 0.0, 0.0, 0.0, 0.0, 0.0, 60.0], $response['report']['chart']['totals']);
        $this->assertSame([
            ['label' => 'Mon, Nov 2', 'transactions' => 1, 'total' => 40.0],
            ['label' => 'Sun, Nov 8', 'transactions' => 1, 'total' => 60.0],
        ], $response['report']['rows']);
    }

    public function test_monthly_report_includes_leap_day_without_adjacent_months(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-JANUARY', '10.00', '2024-01-31 23:59:59'],
            ['SYN-FEBRUARY-START', '40.00', '2024-02-01 00:00:00'],
            ['SYN-LEAP-DAY', '60.00', '2024-02-29 23:59:59'],
            ['SYN-MARCH', '20.00', '2024-03-01 00:00:00'],
        ] as [$number, $total, $date]) {
            $this->createReportSale($owner, $number, $total, $date);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'monthly', 'date' => '2024-02-14',
        ]));

        $response->assertOk();
        $this->assertSame(['transaction_count' => 2, 'total_sales' => 100.0, 'average_sale' => 50.0], $response['report']['summary']);
        $this->assertCount(29, $response['report']['chart']['labels']);
        $this->assertSame(40.0, $response['report']['chart']['totals'][0]);
        $this->assertSame(60.0, $response['report']['chart']['totals'][28]);
        $this->assertSame([
            ['label' => 'Feb 1', 'transactions' => 1, 'total' => 40.0],
            ['label' => 'Feb 29', 'transactions' => 1, 'total' => 60.0],
        ], $response['report']['rows']);
    }

    public function test_yearly_report_excludes_sales_from_neighboring_years(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach ([
            ['SYN-OLD-YEAR', '10.00', '2025-12-31 23:59:59'],
            ['SYN-JANUARY-START', '40.00', '2026-01-01 00:00:00'],
            ['SYN-DECEMBER-END', '60.00', '2026-12-31 23:59:59'],
            ['SYN-NEW-YEAR', '20.00', '2027-01-01 00:00:00'],
        ] as [$number, $total, $date]) {
            $this->createReportSale($owner, $number, $total, $date);
        }

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'yearly', 'date' => '2026-11-14',
        ]));

        $response->assertOk();
        $this->assertSame(['transaction_count' => 2, 'total_sales' => 100.0, 'average_sale' => 50.0], $response['report']['summary']);
        $this->assertSame(40.0, $response['report']['chart']['totals'][0]);
        $this->assertSame(60.0, $response['report']['chart']['totals'][11]);
        $this->assertSame([
            ['label' => 'Jan', 'transactions' => 1, 'total' => 40.0],
            ['label' => 'Dec', 'transactions' => 1, 'total' => 60.0],
        ], $response['report']['rows']);
    }

    public function test_daily_report_without_sales_has_zero_totals_and_an_empty_breakdown(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'daily', 'date' => '2026-11-14',
        ]));

        $response->assertOk()->assertSee('No sales recorded for this period.');
        $this->assertSame(['transaction_count' => 0, 'total_sales' => 0.0, 'average_sale' => 0.0], $response['report']['summary']);
        $this->assertSame([], $response['report']['rows']);
        $this->assertSame(array_fill(0, 24, 0.0), $response['report']['chart']['totals']);
    }

    public function test_yearly_report_without_sales_has_twelve_zero_buckets(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'yearly', 'date' => '2026-11-14',
        ]));

        $response->assertOk()->assertSee('No sales recorded for this period.');
        $this->assertSame(['transaction_count' => 0, 'total_sales' => 0.0, 'average_sale' => 0.0], $response['report']['summary']);
        $this->assertSame([], $response['report']['rows']);
        $this->assertSame(array_fill(0, 12, 0.0), $response['report']['chart']['totals']);
    }

    public function test_guest_cannot_view_or_download_reports(): void
    {
        foreach ([
            route('reports.index'),
            route('reports.sales.export', ['format' => 'pdf']),
            route('reports.inventory.export', ['format' => 'excel']),
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_cashier_cannot_view_or_download_owner_reports(): void
    {
        $cashier = User::query()->create([
            'name' => 'Synthetic Cashier',
            'email' => 'report-cashier@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'cashier',
            'profile_image' => '',
            'status' => 'active',
        ]);

        foreach ([
            route('reports.index'),
            route('reports.sales.export', ['format' => 'pdf']),
            route('reports.inventory.export', ['format' => 'excel']),
        ] as $url) {
            $this->actingAs($cashier)->get($url)->assertForbidden();
        }
    }

    public function test_reports_reject_invalid_period_date_and_export_formats(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'decade']))
            ->assertSessionHasErrors('period');
        $this->get(route('reports.index', ['date' => 'not-a-date']))
            ->assertSessionHasErrors('date');
        $this->get(route('reports.sales.export', ['period' => 'weekly', 'format' => 'csv']))
            ->assertSessionHasErrors('format');
        $this->get(route('reports.inventory.export', ['format' => 'csv']))
            ->assertSessionHasErrors('format');
        $this->get(route('reports.inventory.export'))
            ->assertSessionHasErrors('format');
    }

    public function test_inventory_report_shows_non_sales_adjustments_for_archived_products_safely(): void
    {
        [$owner, $activeProduct, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($activeProduct, $owner, 'increase', 1, 2, 3, 'Synthetic restock');
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, '<script>alert("demo")</script> archived item');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'monthly', 'date' => '2026-11-14',
        ]));

        $response->assertOk()
            ->assertSee('Stock adjustment history')
            ->assertSee('Synthetic restock')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("demo")</script>', false);
        $this->assertCount(2, $response['adjustments']);
        $this->assertSame($archivedProduct->id, $response['adjustments'][0]->product->id);
    }

    public function test_inventory_report_displays_adjustments_in_philippine_time_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        [$owner, $product] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($product, $owner, 'increase', 1, 2, 3, 'Synthetic midnight restock');

        $this->actingAs($owner)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Dec 03, 2026 12:30 AM')
            ->assertSee('Synthetic midnight restock');
    }

    public function test_inventory_report_shows_an_empty_adjustment_history_message(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'monthly', 'date' => '2026-11-14',
        ]))->assertOk()->assertSee('No non-sales stock adjustments recorded yet.');
    }

    public function test_inventory_adjustment_history_paginates_without_losing_filters_or_archived_products(): void
    {
        [$owner, $activeProduct, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, 'Old archived adjustment');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        for ($number = 1; $number <= 20; $number++) {
            $this->createReportAdjustment($activeProduct, $owner, 'increase', 1, 2, 3, "Synthetic adjustment {$number}");
        }

        $filters = ['period' => 'yearly', 'date' => '2026-11-14'];
        $firstPage = $this->actingAs($owner)->get(route('reports.index', $filters));

        $firstPage->assertOk()
            ->assertSee('Synthetic adjustment 20')
            ->assertSee('adjustments_page=2', false)
            ->assertDontSee('Old archived adjustment');
        $this->assertCount(20, $firstPage['adjustments']);
        $this->assertSame(21, $firstPage['adjustments']->total());
        $this->assertSame('adjustments_page', $firstPage['adjustments']->getPageName());
        $nextPageUrl = $firstPage['adjustments']->nextPageUrl();
        $this->assertStringContainsString('period=yearly', $nextPageUrl);
        $this->assertStringContainsString('date=2026-11-14', $nextPageUrl);
        $this->assertStringContainsString('adjustments_page=2', $nextPageUrl);
        $this->assertStringEndsWith('#inventory-report-panel', $nextPageUrl);

        $secondPage = $this->get($nextPageUrl);
        $secondPage->assertOk()
            ->assertSee('Old archived adjustment')
            ->assertDontSee('Synthetic adjustment 20');
        $this->assertCount(1, $secondPage['adjustments']);
        $this->assertSame($archivedProduct->id, $secondPage['adjustments'][0]->product->id);
        $this->assertSame('yearly', $secondPage['period']);
        $this->assertSame('2026-11-14', $secondPage['date']);
        $this->get(route('reports.index', [...$filters, 'adjustments_page' => 999]))
            ->assertOk()
            ->assertSee('No adjustments on this page.')
            ->assertDontSee('No non-sales stock adjustments recorded yet.');
    }

    public function test_inventory_adjustment_history_rejects_invalid_page_numbers(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $this->actingAs($owner)->get(route('reports.index', ['adjustments_page' => 'invalid']))
            ->assertSessionHasErrors('adjustments_page');
        $this->get(route('reports.index', ['adjustments_page' => 0]))
            ->assertSessionHasErrors('adjustments_page');
    }

    public function test_reports_label_paid_and_unpaid_transactions_as_recorded_sales(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        foreach (['paid', 'unpaid'] as $status) {
            SalesTransaction::query()->create([
                'transaction_no' => 'SYN-'.strtoupper($status),
                'sale_type' => 'walk_in',
                'online_platform' => '',
                'total_amount' => '100.00',
                'payment_status' => $status,
                'recorded_by' => $owner->id,
                'transaction_date' => CarbonImmutable::parse('2026-11-14 09:00:00', 'Asia/Manila')->utc(),
            ]);
        }

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'daily', 'date' => '2026-11-14']))
            ->assertOk()
            ->assertSee('recorded sales')
            ->assertDontSee('completed sales');
    }

    public function test_reports_use_singular_recorded_sale_for_one_transaction(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        SalesTransaction::query()->create([
            'transaction_no' => 'SYN-UNPAID',
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'total_amount' => '100.00',
            'payment_status' => 'unpaid',
            'recorded_by' => $owner->id,
            'transaction_date' => CarbonImmutable::parse('2026-11-14 09:00:00', 'Asia/Manila')->utc(),
        ]);

        $this->actingAs($owner)->get(route('reports.index', ['period' => 'daily', 'date' => '2026-11-14']))
            ->assertOk()
            ->assertSee('recorded sale</p>', false)
            ->assertDontSee('completed sale');
    }

    public function test_sales_pdf_view_labels_transactions_as_recorded_sales(): void
    {
        $report = [
            'start' => CarbonImmutable::parse('2026-11-14'),
            'end' => CarbonImmutable::parse('2026-11-14 23:59:59'),
            'summary' => ['transaction_count' => 2, 'total_sales' => 200.0, 'average_sale' => 100.0],
            'rows' => [['label' => '09:00', 'transactions' => 2, 'total' => 200.0]],
        ];

        $html = view('reports.exports.sales', [
            'reports' => array_fill_keys(['daily', 'weekly', 'monthly', 'yearly'], $report),
            'date' => '2026-11-14',
        ])->render();

        $this->assertStringContainsString('recorded sales', $html);
        $this->assertStringNotContainsString('completed sales', $html);
        foreach (['Daily', 'Weekly', 'Monthly', 'Yearly'] as $period) {
            $this->assertStringContainsString($period.' sales, ', $html);
        }
        $this->assertStringContainsString('These periods overlap; do not add their totals together.', $html);
    }

    public function test_assistant_sales_pdf_view_shows_only_the_selected_period(): void
    {
        $report = [
            'start' => CarbonImmutable::parse('2026-11-01'),
            'end' => CarbonImmutable::parse('2026-11-30 23:59:59'),
            'summary' => ['transaction_count' => 1, 'total_sales' => 250.0, 'average_sale' => 250.0],
            'rows' => [['label' => 'Nov', 'transactions' => 1, 'total' => 250.0]],
        ];

        $html = view('reports.exports.sales', [
            'reports' => ['monthly' => $report], 'date' => '2026-11-02',
        ])->render();

        $this->assertStringContainsString('Monthly sales, November 2026', $html);
        $this->assertStringContainsString('₱250.00', $html);
        $this->assertStringContainsString('<h1>Sales report</h1>', $html);
        $this->assertStringContainsString('<p class="when">November 2026</p>', $html);
        $this->assertStringNotContainsString('These periods overlap', $html);
        $this->assertStringNotContainsString('Yearly sales', $html);
    }

    public function test_pdf_export_headers_show_philippine_generation_time_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        $report = [
            'start' => CarbonImmutable::parse('2026-11-14'),
            'end' => CarbonImmutable::parse('2026-11-14 23:59:59'),
            'summary' => ['transaction_count' => 0, 'total_sales' => 0.0, 'average_sale' => 0.0],
            'rows' => [],
        ];

        $salesHtml = view('reports.exports.sales', [
            'reports' => array_fill_keys(['daily', 'weekly', 'monthly', 'yearly'], $report),
            'date' => '2026-11-14',
        ])->render();
        $inventoryHtml = view('reports.exports.inventory', [
            'products' => collect(),
            'lowStockProducts' => collect(),
            'adjustments' => collect(),
            'stats' => ['product_count' => 0, 'total_units' => 0, 'stock_value' => 0],
            'lowStockCount' => 0,
        ])->render();

        foreach ([$salesHtml, $inventoryHtml] as $html) {
            $this->assertStringContainsString('Dec 3, 2026<br>12:30 AM', $html);
            $this->assertStringNotContainsString('&amp;#8226;', $html);
        }
    }

    public function test_sales_exports_include_all_four_periods_for_one_reference_date(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportSale($owner, 'SYN-TODAY', '100.00', '2026-11-14 09:00:00');
        $this->createReportSale($owner, 'SYN-YESTERDAY', '50.00', '2026-11-13 10:00:00');
        $this->createReportSale($owner, 'SYN-OCTOBER', '25.00', '2026-10-10 10:00:00');

        $excel = $this->actingAs($owner)->get(route('reports.sales.export', ['date' => '2026-11-14', 'format' => 'excel']));
        $excel->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $sheet = IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Periods overlap: do not add the four totals together.', $sheet->getCell('A3')->getValue());
        $totals = [];

        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $label = $sheet->getCell('A'.$row)->getValue();
            if (in_array($label, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
                $totals[$label] = [
                    'range' => $sheet->getCell('B'.$row)->getValue(),
                    'total' => $sheet->getCell('B'.($row + 1))->getValue(),
                    'transactions' => $sheet->getCell('B'.($row + 2))->getValue(),
                ];
            }
        }

        $this->assertSame(['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], array_keys($totals));
        $this->assertSame(['range' => 'Nov 14, 2026', 'total' => 100.0, 'transactions' => 1], $totals['DAILY']);
        $this->assertSame(['range' => 'Nov 9, 2026 - Nov 15, 2026', 'total' => 150.0, 'transactions' => 2], $totals['WEEKLY']);
        $this->assertSame(['range' => 'Nov 1, 2026 - Nov 30, 2026', 'total' => 150.0, 'transactions' => 2], $totals['MONTHLY']);
        $this->assertSame(['range' => 'Jan 1, 2026 - Dec 31, 2026', 'total' => 175.0, 'transactions' => 3], $totals['YEARLY']);

        $chartReader = IOFactory::createReader('Xlsx');
        $chartReader->setIncludeCharts(true);
        $chartSheet = $chartReader->load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        $charts = $chartSheet->getChartCollection();
        $this->assertCount(4, $charts);
        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($excel->baseResponse->getFile()->getPathname()));
        foreach (['daily' => 24, 'weekly' => 7, 'monthly' => 30, 'yearly' => 12] as $period => $buckets) {
            $index = array_search($period, ['daily', 'weekly', 'monthly', 'yearly'], true);
            $this->assertSame(ucfirst($period).' Sales (PHP)', $charts[$index]->getTitle()->getCaptionText());
            $series = $charts[$index]->getPlotArea()->getPlotGroupByIndex(0);
            $sectionRow = $this->spreadsheetSectionRow($chartSheet, strtoupper($period));
            $first = $sectionRow + 1;
            $last = $sectionRow + $buckets;
            $this->assertSame("'Sales Report'!\$F\${$first}:\$F\${$last}", $series->getPlotValues()[0]->getDataSource());
            $this->assertSame("'Sales Report'!\$E\${$first}:\$E\${$last}", $series->getPlotCategories()[0]->getDataSource());
            $chartTotal = 0.0;
            for ($row = $first; $row <= $last; $row++) {
                $chartTotal += (float) $chartSheet->getCell('F'.$row)->getValue();
            }
            $this->assertSame((float) $totals[strtoupper($period)]['total'], $chartTotal);
            $chartXml = $archive->getFromName('xl/charts/chart'.($index + 1).'.xml');
            $this->assertIsString($chartXml);
            $this->assertStringContainsString('ptCount val="'.$buckets.'"', $chartXml);
        }
        $archive->close();

        $pdf = $this->get(route('reports.sales.export', ['date' => '2026-11-14', 'format' => 'pdf']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(5, substr_count($pdf->getContent(), '/Subtype /Image'), 'Four graphs and the logo.');
        $reports = [];
        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            $reports[$period] = app(ReportService::class)->salesReport($period, CarbonImmutable::parse('2026-11-14'));
        }
        $html = view('reports.exports.sales', ['reports' => $reports, 'date' => '2026-11-14'])->render();
        foreach (['100.00', '150.00', '175.00'] as $amount) {
            $this->assertStringContainsString('₱'.$amount, $html);
        }
    }

    private function spreadsheetSectionRow(Worksheet $sheet, string $section): int
    {
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            if ($sheet->getCell('A'.$row)->getValue() === $section) {
                return $row;
            }
        }

        $this->fail("Missing {$section} in sales workbook.");
    }

    public function test_sales_pdf_renders_four_readable_graph_images_including_empty_periods(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();
        $chartImage = app(ReportChartImage::class);
        $reports = [];
        $images = [];

        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            $reports[$period] = app(ReportService::class)->salesReport($period, CarbonImmutable::parse('2026-11-14'));
            $images[$period] = $chartImage->brandBars($reports[$period]['chart']['labels'], $reports[$period]['chart']['totals']);
            $this->assertSame([1600, 440], array_slice(getimagesizefromstring(base64_decode($images[$period])), 0, 2));
        }

        $html = view('reports.exports.sales', ['reports' => $reports, 'date' => '2026-11-14', 'chartImages' => $images])->render();
        $this->assertSame(4, substr_count($html, 'class="chart" src="data:image/png;base64,'));
        $this->assertStringContainsString('Daily sales graph', $html);
        $this->actingAs($owner)->get(route('reports.sales.export', ['date' => '2026-11-14', 'format' => 'pdf']))
            ->assertOk();
    }

    public function test_sales_excel_export_labels_all_four_periods_when_there_are_no_sales(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        $response = $this->actingAs($owner)->get(route('reports.sales.export', ['date' => '2026-11-14', 'format' => 'excel']));

        $response->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $periods = [];
        $emptyMessages = 0;

        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $label = $sheet->getCell('A'.$row)->getValue();
            if (in_array($label, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
                $periods[] = $label;
                $this->assertSame(0.0, $sheet->getCell('B'.($row + 1))->getValue());
            }

            if ($label === 'No sales recorded for this period.') {
                $emptyMessages++;
            }
        }

        $this->assertSame(['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], $periods);
        $this->assertSame(4, $emptyMessages);
    }

    public function test_report_pdfs_carry_the_store_fonts_and_number_every_page(): void
    {
        [$owner] = $this->createProductsWithRecordedAndUnknownDates();

        foreach (['reports.sales.export', 'reports.inventory.export'] as $route) {
            $pdf = $this->actingAs($owner)->get(route($route, ['date' => '2026-11-14', 'format' => 'pdf']))->assertOk()->getContent();

            foreach (['Inter-Regular', 'Inter-Bold', 'Montserrat-ExtraBold'] as $font) {
                $this->assertStringContainsString($font, $pdf);
            }
        }

        // Four periods, each on its own page.
        $reports = collect(['daily', 'weekly', 'monthly', 'yearly'])->mapWithKeys(fn (string $period): array => [$period => app(ReportService::class)->salesReport($period, CarbonImmutable::parse('2026-11-14'))])->all();
        $document = app(ReportPdf::class)->make('reports.exports.sales', ['reports' => $reports, 'date' => '2026-11-14']);
        $this->assertSame(4, $document->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_inventory_pdf_view_includes_recorded_and_unknown_collection_dates(): void
    {
        [, $datedProduct, $legacyProduct] = $this->createProductsWithRecordedAndUnknownDates();

        $html = view('reports.exports.inventory', [
            'products' => collect([$datedProduct, $legacyProduct]),
            'lowStockProducts' => collect(),
            'adjustments' => collect(),
            'stats' => ['product_count' => 2, 'total_units' => 4, 'stock_value' => 400],
            'lowStockCount' => 0,
        ])->render();

        $this->assertStringContainsString('Collection date', $html);
        $this->assertStringContainsString('Oct 15, 2026', $html);
        $this->assertStringContainsString('Not recorded', $html);
    }

    public function test_inventory_pdf_view_includes_actual_product_categories(): void
    {
        [, $datedProduct, $legacyProduct] = $this->createProductsWithRecordedAndUnknownDates();

        $html = view('reports.exports.inventory', [
            'products' => collect([$datedProduct, $legacyProduct]),
            'lowStockProducts' => collect(),
            'adjustments' => collect(),
            'stats' => ['product_count' => 2, 'total_units' => 4, 'stock_value' => 400],
            'lowStockCount' => 0,
        ])->render();

        $this->assertStringContainsString('<td>Pants</td>', $html);
        $this->assertStringNotContainsString('<td>Uncategorized</td>', $html);
    }

    public function test_inventory_pdf_view_includes_archived_product_adjustments_and_escapes_reasons(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        [$owner, , $product] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($product, $owner, 'decrease', 1, 2, 1, '<script>alert("demo")</script> damaged');
        $product->update(['status' => 'archived']);
        $product->delete();

        $html = view('reports.exports.inventory', [
            'products' => collect(),
            'lowStockProducts' => collect(),
            'adjustments' => InventoryAdjustment::with(['product', 'adjustedBy'])->get(),
            'stats' => ['product_count' => 0, 'total_units' => 0, 'stock_value' => 0],
            'lowStockCount' => 0,
        ])->render();

        $this->assertStringContainsString('Stock adjustment history', $html);
        $this->assertStringContainsString('Synthetic Pants', $html);
        $this->assertStringContainsString('Dec 3, 2026 12:30 AM', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert("demo")</script>', $html);
    }

    public function test_inventory_pdf_includes_all_low_stock_products_and_adjustment_history(): void
    {
        [$owner, $lowStockProduct, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $lowStockProduct->update(['quantity' => 1]);
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, 'Synthetic damage');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        $html = view('reports.exports.inventory', [
            'products' => collect([$lowStockProduct->load('category')]),
            'lowStockProducts' => collect([$lowStockProduct]),
            'adjustments' => InventoryAdjustment::with(['product', 'adjustedBy'])->get(),
            'stats' => ['product_count' => 1, 'total_units' => 1, 'stock_value' => 100.0],
            'lowStockCount' => 1,
        ])->render();

        $this->assertStringContainsString('Low stock details', $html);
        $this->assertStringContainsString('All active products', $html);
        $this->assertStringContainsString('Stock adjustment history', $html);
        $this->assertStringContainsString('Synthetic damage', $html);
        $this->assertStringContainsString('Oct 15, 2026', $html);

        $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_inventory_excel_rows_include_recorded_and_unknown_collection_dates(): void
    {
        [, $datedProduct, $legacyProduct] = $this->createProductsWithRecordedAndUnknownDates();

        $export = new InventoryReportExport(collect([$datedProduct, $legacyProduct]));
        $rows = iterator_to_array($export->generator(), false);
        $productRow = $this->inventorySectionDataRow($rows, 'All Active Products');

        $this->assertSame('Wear Me Maanyag - Inventory Report', $export->headings()[0]);
        $this->assertSame('Collection Date', $rows[$productRow - 1][3]);
        $this->assertSame('2026-10-15', $rows[$productRow][3]);
        $this->assertSame('Not recorded', $rows[$productRow + 1][3]);
    }

    public function test_inventory_excel_rows_include_actual_product_categories(): void
    {
        [, $datedProduct, $legacyProduct] = $this->createProductsWithRecordedAndUnknownDates();

        $rows = iterator_to_array((new InventoryReportExport(collect([$datedProduct, $legacyProduct])))->generator(), false);
        $productRow = $this->inventorySectionDataRow($rows, 'All Active Products');

        $this->assertSame('Pants', $rows[$productRow][2]);
        $this->assertSame('Pants', $rows[$productRow + 1][2]);
    }

    public function test_inventory_excel_rows_include_archived_product_adjustments_as_a_separate_table(): void
    {
        [$owner, $activeProduct, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, '=HYPERLINK("https://example.test","demo")');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        $rows = iterator_to_array((new InventoryReportExport(
            collect([$activeProduct->load('category')]),
            InventoryAdjustment::with(['product', 'adjustedBy'])->get(),
        ))->generator(), false);
        $productRow = $this->inventorySectionDataRow($rows, 'All Active Products');
        $adjustmentRow = $this->inventorySectionDataRow($rows, 'Stock Adjustment History');

        $this->assertSame('SYN-001', $rows[$productRow][0]);
        $this->assertSame([''], $rows[$adjustmentRow - 3]);
        $this->assertSame(['Stock Adjustment History'], $rows[$adjustmentRow - 2]);
        $this->assertSame(['Recorded', 'Product', 'Direction', 'Quantity', 'Before', 'After', 'Reason', 'Owner'], $rows[$adjustmentRow - 1]);
        $this->assertSame('Synthetic Pants', $rows[$adjustmentRow][1]);
        $this->assertSame('Decrease', $rows[$adjustmentRow][2]);
        $this->assertSame([1, 2, 1], array_slice($rows[$adjustmentRow], 3, 3));
        $this->assertSame('\'=HYPERLINK("https://example.test","demo")', $rows[$adjustmentRow][6]);
        $this->assertSame('Synthetic Owner', $rows[$adjustmentRow][7]);
    }

    public function test_inventory_excel_rows_explain_when_no_adjustment_history_exists(): void
    {
        [, $datedProduct, $legacyProduct] = $this->createProductsWithRecordedAndUnknownDates();

        $rows = iterator_to_array((new InventoryReportExport(collect([$datedProduct, $legacyProduct])))->generator(), false);
        $adjustmentRow = $this->inventorySectionDataRow($rows, 'Stock Adjustment History');

        $this->assertSame(['No non-sales stock adjustments recorded yet.'], $rows[$adjustmentRow]);
    }

    public function test_inventory_excel_treats_product_names_starting_with_a_formula_as_text(): void
    {
        [, $product] = $this->createProductsWithRecordedAndUnknownDates();
        $product->product_name = '=1+1';

        $rows = iterator_to_array((new InventoryReportExport(collect([$product])))->generator(), false);

        $this->assertSame("'=1+1", $rows[$this->inventorySectionDataRow($rows, 'All Active Products')][1]);
    }

    public function test_inventory_excel_download_contains_adjustment_history_as_plain_text(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Manila'));
        [$owner, , $product] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($product, $owner, 'decrease', 1, 2, 1, '=1+1');
        $product->update(['status' => 'archived']);
        $product->delete();

        $response = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('inventory-report-2026-12-03.xlsx', $response->headers->get('Content-Disposition'));
        $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $generatedRow = $this->spreadsheetSectionRow($sheet, 'Generated');
        $adjustmentRow = $this->spreadsheetSectionDataRow($sheet, 'Stock Adjustment History');
        $this->assertSame('2026-12-03 00:30', $sheet->getCell('B'.$generatedRow)->getValue());
        $this->assertSame('2026-12-03 00:30:00', $sheet->getCell('A'.$adjustmentRow)->getValue());
        $this->assertSame('Synthetic Pants', $sheet->getCell('B'.$adjustmentRow)->getValue());
        $this->assertSame("'=1+1", $sheet->getCell('G'.$adjustmentRow)->getValue());
        $this->assertSame('Synthetic Owner', $sheet->getCell('H'.$adjustmentRow)->getValue());
    }

    public function test_inventory_excel_download_includes_adjustments_beyond_the_first_database_chunk(): void
    {
        [$owner, $activeProduct, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, 'Old archived adjustment');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        for ($number = 1; $number <= 204; $number++) {
            $this->createReportAdjustment($activeProduct, $owner, 'increase', 1, 2, 3, "Synthetic adjustment {$number}");
        }

        $response = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $response->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $adjustmentRow = $this->spreadsheetSectionDataRow($sheet, 'Stock Adjustment History');
        $this->assertSame('Synthetic adjustment 204', $sheet->getCell('G'.$adjustmentRow)->getValue());
        $this->assertSame('Old archived adjustment', $sheet->getCell('G'.($adjustmentRow + 204))->getValue());
        $this->assertSame('Synthetic Pants', $sheet->getCell('B'.($adjustmentRow + 204))->getValue());
        $this->assertSame($adjustmentRow + 204, $sheet->getHighestDataRow());
    }

    public function test_inventory_excel_download_contains_overview_low_stock_products_and_archived_adjustments(): void
    {
        [$owner, $product, $archivedProduct] = $this->createProductsWithRecordedAndUnknownDates();
        $product->update(['quantity' => 1]);
        $this->createReportAdjustment($archivedProduct, $owner, 'decrease', 1, 2, 1, 'Synthetic damaged item');
        $archivedProduct->update(['status' => 'archived']);
        $archivedProduct->delete();

        $response = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $response->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $overviewRow = $this->spreadsheetSectionDataRow($sheet, 'Inventory Overview') - 1;
        $this->assertSame(1, $sheet->getCell('B'.$overviewRow)->getValue());
        $this->assertSame(1, $sheet->getCell('B'.($overviewRow + 1))->getValue());
        $this->assertSame(100.0, $sheet->getCell('B'.($overviewRow + 2))->getValue());
        $this->assertSame(1, $sheet->getCell('B'.($overviewRow + 3))->getValue());
        $lowStockRow = $this->spreadsheetSectionDataRow($sheet, 'Low stock details');
        $this->assertSame('SYN-001', $sheet->getCell('A'.$lowStockRow)->getValue());
        $this->assertSame('2026-10-15', $sheet->getCell('D'.$lowStockRow)->getValue());
        $productRow = $this->spreadsheetSectionDataRow($sheet, 'All Active Products');
        $this->assertSame('Low stock', $sheet->getCell('H'.$productRow)->getValue());
        $adjustmentRow = $this->spreadsheetSectionDataRow($sheet, 'Stock Adjustment History');
        $this->assertSame('Synthetic damaged item', $sheet->getCell('G'.$adjustmentRow)->getValue());
        $this->assertSame('Synthetic Pants', $sheet->getCell('B'.$adjustmentRow)->getValue());
    }

    public function test_inventory_excel_download_shows_zero_totals_and_empty_sections(): void
    {
        [$owner, $first, $second] = $this->createProductsWithRecordedAndUnknownDates();
        foreach ([$first, $second] as $product) {
            $product->update(['status' => 'archived']);
            $product->delete();
        }

        $response = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $response->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $overviewRow = $this->spreadsheetSectionDataRow($sheet, 'Inventory Overview') - 1;
        $this->assertSame(0, $sheet->getCell('B'.$overviewRow)->getValue());
        $this->assertSame(0, $sheet->getCell('B'.($overviewRow + 1))->getValue());
        $this->assertSame(0.0, $sheet->getCell('B'.($overviewRow + 2))->getValue());
        $this->assertSame('No low-stock products.', $sheet->getCell('A'.$this->spreadsheetSectionDataRow($sheet, 'Low stock details'))->getValue());
        $this->assertSame('No active products yet.', $sheet->getCell('A'.$this->spreadsheetSectionDataRow($sheet, 'All Active Products'))->getValue());
        $this->assertSame('No non-sales stock adjustments recorded yet.', $sheet->getCell('A'.$this->spreadsheetSectionDataRow($sheet, 'Stock Adjustment History'))->getValue());
    }

    public function test_inventory_exports_graph_only_the_top_ten_active_products_but_keep_complete_tables(): void
    {
        [$owner, $first, $archived] = $this->createProductsWithRecordedAndUnknownDates();
        $archived->update(['quantity' => 99, 'status' => 'archived']);

        for ($quantity = 3; $quantity <= 13; $quantity++) {
            $product = $first->replicate();
            $product->product_code = 'SYN-'.sprintf('%03d', $quantity);
            $product->product_name = 'Synthetic Stock '.$quantity;
            $product->quantity = $quantity;
            $product->save();
        }

        $excel = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $excel->assertOk();
        $reader = IOFactory::createReader('Xlsx');
        $reader->setIncludeCharts(true);
        $sheet = $reader->load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Top 10 Active Products by Units in Stock', $sheet->getCell('A2')->getValue());
        $this->assertSame(13, $sheet->getCell('K3')->getValue());
        $this->assertSame(4, $sheet->getCell('K12')->getValue());
        $this->assertStringContainsString('SYN-013', $sheet->getCell('J3')->getValue());
        $this->assertStringNotContainsString('SYN-002', implode(' ', array_map(fn (int $row): string => (string) $sheet->getCell('J'.$row)->getValue(), range(3, 12))));
        $this->assertCount(1, $sheet->getChartCollection());
        $chart = $sheet->getChartCollection()[0];
        $this->assertSame('Top 10 Active Products by Units in Stock', $chart->getTitle()->getCaptionText());
        $this->assertSame("'Inventory Report'!\$K\$3:\$K\$12", $chart->getPlotArea()->getPlotGroupByIndex(0)->getPlotValues()[0]->getDataSource());
        $this->assertSame("'Inventory Report'!\$J\$3:\$J\$12", $chart->getPlotArea()->getPlotGroupByIndex(0)->getPlotCategories()[0]->getDataSource());
        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($excel->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('ptCount val="10"', $archive->getFromName('xl/charts/chart1.xml'));
        $archive->close();
        $productRow = $this->spreadsheetSectionDataRow($sheet, 'All Active Products');
        $productCodes = array_map(fn (int $row): string => (string) $sheet->getCell('A'.$row)->getValue(), range($productRow, $productRow + 11));
        $this->assertContains('SYN-001', $productCodes);
        $this->assertContains('SYN-013', $productCodes);
        $this->assertNotContains('SYN-002', $productCodes);

        $pdf = $this->get(route('reports.inventory.export', ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame(2, substr_count($pdf->getContent(), '/Subtype /Image'), 'The graph and the logo.');
        $html = view('reports.exports.inventory', [
            'products' => app(ReportService::class)->inventoryProducts(),
            'lowStockProducts' => collect(),
            'adjustments' => collect(),
            'stats' => ['product_count' => 12, 'total_units' => 90, 'stock_value' => 9000],
            'lowStockCount' => 0,
            'stockChartImage' => app(ReportChartImage::class)->stockBars(ReportChartImage::topStockProducts(app(ReportService::class)->inventoryProducts())),
        ])->render();
        $this->assertStringContainsString('Top 10 active products by units in stock', $html);
        $this->assertSame(1, substr_count($html, 'class="stock-chart" src="data:image/png;base64,'));
    }

    public function test_empty_inventory_exports_show_an_empty_stock_graph(): void
    {
        [$owner, $first, $second] = $this->createProductsWithRecordedAndUnknownDates();
        foreach ([$first, $second] as $product) {
            $product->update(['status' => 'archived']);
            $product->delete();
        }

        $excel = $this->actingAs($owner)->get(route('reports.inventory.export', ['format' => 'excel']));

        $excel->assertOk();
        $reader = IOFactory::createReader('Xlsx');
        $reader->setIncludeCharts(true);
        $sheet = $reader->load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('No active products', $sheet->getCell('J3')->getValue());
        $this->assertSame(0, $sheet->getCell('K3')->getValue());
        $this->assertCount(1, $sheet->getChartCollection());
        $this->assertSame("'Inventory Report'!\$K\$3:\$K\$3", $sheet->getChartCollection()[0]->getPlotArea()->getPlotGroupByIndex(0)->getPlotValues()[0]->getDataSource());

        $pdf = $this->get(route('reports.inventory.export', ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame(2, substr_count($pdf->getContent(), '/Subtype /Image'), 'The graph and the logo.');
        $image = app(ReportChartImage::class)->stockBars(ReportChartImage::topStockProducts(collect()));
        $this->assertSame([1600, 220], array_slice(getimagesizefromstring(base64_decode($image)), 0, 2));
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function inventorySectionDataRow(array $rows, string $section): int
    {
        $index = array_search([$section], $rows, true);
        $this->assertNotFalse($index);

        return $index + 2;
    }

    private function spreadsheetSectionDataRow(Worksheet $sheet, string $section): int
    {
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            if ($sheet->getCell('A'.$row)->getValue() === $section) {
                return $row + 2;
            }
        }

        $this->fail("Missing {$section} section in inventory workbook.");
    }

    private function createReportSale(User $owner, string $number, string $total, string $date): void
    {
        SalesTransaction::query()->create([
            'transaction_no' => $number,
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'total_amount' => $total,
            'payment_status' => 'paid',
            'recorded_by' => $owner->id,
            'transaction_date' => CarbonImmutable::parse($date, 'Asia/Manila')->utc(),
        ]);
    }

    private function createReportAdjustment(Product $product, User $owner, string $direction, int $quantity, int $before, int $after, string $reason): void
    {
        InventoryAdjustment::query()->create([
            'product_id' => $product->id,
            'adjusted_by' => $owner->id,
            'direction' => $direction,
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array{0: User, 1: Product, 2: Product}
     */
    private function createProductsWithRecordedAndUnknownDates(): array
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'owner@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => '',
            'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Pants', 'status' => 'active']);
        $datedProduct = Product::query()->create([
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
        $legacyProduct = $datedProduct->replicate();
        $legacyProduct->product_code = 'SYN-002';
        $legacyProduct->collection_date = null;
        $legacyProduct->save();

        return [$owner, $datedProduct, $legacyProduct];
    }
}
