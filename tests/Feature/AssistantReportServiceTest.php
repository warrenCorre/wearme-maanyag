<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantReportService;
use App\Services\Assistant\AssistantReportSpec;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class AssistantReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_spec_allows_only_canonical_supported_sections_and_pdf_for_now(): void
    {
        $spec = AssistantReportSpec::fromArguments([
            'sections' => ['low_stock', 'inventory_totals'], 'format' => 'pdf',
        ]);

        $this->assertSame(['inventory_totals', 'low_stock'], $spec->sections);
        $this->assertSame('inventory_totals,low_stock', $spec->encodedSections());
        $this->assertSame($spec->sections, AssistantReportSpec::fromEncoded('pdf', $spec->encodedSections())->sections);

        foreach ([
            ['format' => 'docx', 'sections' => ['low_stock']],
            ['format' => 'pdf', 'sections' => []],
            ['format' => 'pdf', 'sections' => ['low_stock', 'low_stock']],
            ['format' => 'pdf', 'sections' => ['customer_details']],
            ['format' => 'pdf', 'sections' => [['low_stock']]],
        ] as $arguments) {
            try {
                AssistantReportSpec::fromArguments($arguments);
                $this->fail('Invalid report specification was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_requested_current_sections_are_built_from_verified_local_records_only(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'report-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Outerwear', 'status' => 'active']);
        Product::query()->create([
            'product_code' => 'SYN-REPORT-1', 'product_name' => 'Synthetic Jacket', 'category_id' => $category->id,
            'description' => 'Synthetic product.', 'collection_date' => '2026-11-30', 'price' => 250,
            'quantity' => 1, 'low_stock_threshold' => 2, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);

        $spec = AssistantReportSpec::fromArguments([
            'format' => 'pdf', 'sections' => ['active_products', 'inventory_totals', 'low_stock'],
        ]);
        $report = app(AssistantReportService::class)->build($spec, CarbonImmutable::parse('2026-12-02', 'Asia/Manila'));

        $this->assertSame('2026-12-02', $report['date']);
        $this->assertSame(['Current inventory totals', 'Current active products', 'Current low-stock products'], array_column($report['sections'], 'title'));
        $this->assertSame(1, $report['sections'][0]['metrics'][0]['value']);
        $this->assertSame(1, $report['sections'][0]['metrics'][1]['value']);
        $this->assertSame('Synthetic Jacket', $report['sections'][1]['rows'][0][1]);
        $this->assertSame([['Synthetic Jacket', 1, 2]], $report['sections'][2]['rows']);
        $this->assertCount(3, $report['sections']);
    }

    public function test_store_signals_pdf_section_contains_only_bounded_aggregate_assessment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00:00', 'Asia/Manila'));
        $spec = AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => ['store_signals']]);

        $report = app(AssistantReportService::class)->build($spec, now('Asia/Manila'));

        $this->assertSame('store_signals', $spec->encodedSections());
        $this->assertSame('Store sales signals', $report['sections'][0]['title']);
        $this->assertSame('text', $report['sections'][0]['type']);
        $this->assertSame('signals', $report['sections'][0]['style']);
        $this->assertCount(4, $report['sections'][0]['lines']);
        $this->assertStringContainsString('December 1–5, 2026', $report['sections'][0]['lines'][0]);
        $this->assertStringContainsString('November 1–5, 2026', $report['sections'][0]['lines'][0]);
        $this->assertStringContainsString('isn\'t a proven cause', $report['sections'][0]['lines'][3]);
        $this->assertStringNotContainsString('customer', json_encode($report['sections'][0]['lines'], JSON_THROW_ON_ERROR));

        $html = view('reports.exports.assistant-report', [
            'sections' => $report['sections'], 'generatedAt' => now('Asia/Manila'),
        ])->render();
        $this->assertStringContainsString('class="note signals-note"', $html);
        $this->assertStringContainsString('<p>You currently have', $html);

        $this->expectException(InvalidArgumentException::class);
        AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => ['store_signals'], 'as_of' => '2026-12-01']);
    }

    public function test_historical_report_spec_rejects_other_store_areas_and_future_or_invalid_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Manila'));
        $valid = AssistantReportSpec::fromArguments([
            'format' => 'pdf', 'sections' => ['active_products', 'inventory_totals'], 'as_of' => '2026-12-01',
        ]);
        $this->assertSame('2026-12-01', $valid->asOf);
        $this->assertSame($valid->sections, AssistantReportSpec::fromEncoded('pdf', $valid->encodedSections(), '2026-12-01')->sections);

        foreach (['2026-12-03', '2026-12-04', '2026-02-30'] as $date) {
            try {
                AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => ['active_products'], 'as_of' => $date]);
                $this->fail('Unsupported historical date was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        try {
            AssistantReportSpec::fromArguments(['format' => 'pdf', 'sections' => ['active_products', 'unpaid_balances'], 'as_of' => '2026-12-01']);
            $this->fail('Current unpaid balances were mixed into a historical report.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_selected_adjustment_sections_use_verified_aggregate_totals_without_reasons_or_product_details(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'adjustment-report-owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
        $category = Category::query()->create(['category_name' => 'Outerwear', 'status' => 'active']);
        $product = Product::query()->create([
            'product_code' => 'SYN-ADJUST-1', 'product_name' => 'Synthetic Jacket', 'category_id' => $category->id,
            'description' => 'Synthetic product.', 'collection_date' => null, 'price' => 250,
            'quantity' => 5, 'low_stock_threshold' => 2, 'image' => 'products/synthetic.jpg',
            'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        foreach ([['increase', 2, 'other'], ['decrease', 1, 'damaged']] as [$direction, $quantity, $reasonKind]) {
            DB::table('tbl_inventory_adjustments')->insert([
                'product_id' => $product->id, 'adjusted_by' => $owner->id,
                'direction' => $direction, 'quantity' => $quantity,
                'quantity_before' => 5, 'quantity_after' => $direction === 'increase' ? 7 : 4,
                'reason' => 'Synthetic private adjustment reason', 'reason_kind' => $reasonKind,
                'created_at' => '2026-12-02 04:00:00',
            ]);
        }

        $spec = AssistantReportSpec::fromArguments([
            'format' => 'pdf', 'sections' => ['damaged_adjustments', 'inventory_totals', 'stock_adjustments'],
        ]);
        $report = app(AssistantReportService::class)->build($spec, CarbonImmutable::parse('2026-12-02', 'Asia/Manila'));

        $this->assertSame(['Current inventory totals', 'Non-sales stock adjustments', 'Damaged-item adjustments'], array_column($report['sections'], 'title'));
        $this->assertStringContainsString('up 1 time (2 items added) and down 1 time (1 item removed)', $report['sections'][1]['lines'][0]);
        $this->assertStringContainsString('1 damaged-item adjustment, removing 1 item', $report['sections'][2]['lines'][0]);
        $this->assertStringContainsString('All recorded time', $report['sections'][1]['scope']);
        $this->assertStringNotContainsString('**', json_encode($report, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Synthetic private adjustment reason', json_encode($report, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Synthetic Jacket', json_encode($report, JSON_THROW_ON_ERROR));
    }
}
