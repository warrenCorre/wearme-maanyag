<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\AssistantReportService;
use App\Services\AssistantReportSpec;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
