<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\ReportDocument;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ReportDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Manila'));
        $this->owner = $this->user('store_owner', 'owner@example.test');
    }

    public function test_the_sales_and_stock_reports_download_as_word_with_the_store_figures(): void
    {
        $category = Category::query()->create(['category_name' => 'Synthetic Tops', 'status' => 'active']);
        Product::query()->create([
            'product_code' => 'SYN-1', 'product_name' => 'Tops & <Tees>', 'category_id' => $category->id, 'price' => 150,
            'quantity' => 0, 'low_stock_threshold' => 2, 'collection_date' => '2026-12-01', 'status' => 'active', 'description' => '', 'image' => '',
            'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
        SalesTransaction::query()->create([
            'transaction_no' => 'SYN-SALE', 'sale_type' => 'walk_in', 'online_platform' => '', 'total_amount' => 1250.5, 'payment_status' => 'paid',
            'recorded_by' => $this->owner->id, 'transaction_date' => CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Manila')->utc(),
        ]);
        $this->actingAs($this->owner);

        $sales = $this->get(route('reports.sales.export', ['period' => 'monthly', 'date' => '2026-12-14', 'format' => 'word']))
            ->assertOk()->assertDownload('sales-report-monthly-2026-12-14.docx');
        $text = $this->text($sales->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('Sales report, December 2026', $text);
        $this->assertStringContainsString('Total sales ₱1,250.50 Transactions 1', $text);

        $stock = $this->get(route('reports.inventory.export', ['format' => 'word']))->assertOk()->assertDownload('inventory-report-2026-12-14.docx');
        $text = $this->text($stock->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('SYN-1 Tops & <Tees> Synthetic Tops Dec 1, 2026', $text);
        $this->assertStringContainsString('Out of stock', $text);
    }

    public function test_a_report_keeps_its_headings_bullets_notes_and_repeated_table_headings(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'word');
        app(ReportDocument::class)->save([
            'title' => 'Synthetic report', 'period' => null, 'compared_with' => null, 'filter' => null, 'points' => ['One main point.'],
            'notes' => ['items' => ['Restock the synthetic tote.'], 'written' => 'Dec 14, 2026'],
            'sections' => [
                ['name' => 'low_stock', 'title' => 'Low stock', 'scope' => 'Now.', 'columns' => ['Product', 'Category', 'Stock'], 'empty' => '-',
                    'rows' => [[["Synthetic\x0BTote", 'text'], ['Bags', 'text'], [0, 'count']]]],
                ['name' => 'unpaid', 'title' => 'Unpaid sales', 'scope' => 'Now.', 'columns' => ['Sale'], 'empty' => 'Nothing is unpaid.', 'rows' => []],
            ],
        ], $path);
        $xml = $this->part($path);
        unlink($path);

        $this->assertStringContainsString('w:val="Heading1"', $xml);
        $this->assertSame(3, substr_count($xml, 'w:val="Heading2"'));
        $this->assertSame(2, substr_count($xml, '<w:numPr>'));
        $this->assertStringContainsString('<w:tblHeader', $xml);

        foreach (['SyntheticTote', 'Sold out', 'Nothing is unpaid.', 'Written by AI'] as $expected) {
            $this->assertStringContainsString($expected, $xml);
        }
    }

    public function test_a_cashier_cannot_download_word_reports(): void
    {
        $this->actingAs($this->user('cashier', 'cashier@example.test'));

        foreach (['reports.sales.export', 'reports.inventory.export'] as $route) {
            $this->get(route($route, ['format' => 'word']))->assertForbidden();
        }
    }

    private function part(string $path): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertNotFalse(simplexml_load_string($xml), 'Word can only open well-formed content.');

        return $xml;
    }

    private function text(string $path): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</w:p>', ' ', $this->part($path))), ENT_QUOTES | ENT_XML1)));
    }

    private function user(string $role, string $email): User
    {
        return User::query()->create(['name' => 'Synthetic User', 'email' => $email, 'phone' => '09170000000', 'address' => 'Synthetic address', 'profile_image' => '', 'password' => 'password', 'role' => $role, 'status' => 'active']);
    }
}
