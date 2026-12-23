<?php

namespace Tests\Feature;

use App\Exports\ReportWorkbook;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantChatFileMaker;
use App\Services\Assistant\AssistantReportBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The reports Maanyag builds from the Owner's own words: the file must hold exactly what was asked.
 */
class AssistantReportBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $dress;

    private Product $bag;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'Asia/Manila'));
        $this->owner = $this->user('store_owner', 'owner-report@example.test');
        $this->actingAs($this->owner);
        $this->dress = $this->product('Synthetic Floral', 'Dresses', 100, 5);
        $this->bag = $this->product('Synthetic Tote', 'Bags', 50, 1);
        $this->product('Synthetic Scarf', 'Accessories', 30, 4);

        $this->sale('2026-12-03 02:00:00', 'walk_in', '', [[$this->dress, 2], [$this->bag, 1]]);
        $this->sale('2026-12-10 02:00:00', 'online', 'TikTok', [[$this->bag, 3]], paid: 50);
        // 1 AM on December 14 in the Philippines is still December 13 in UTC.
        $this->sale('2026-12-13 17:00:00', 'online', 'Facebook', [[$this->dress, 1]]);
        $this->sale('2026-11-05 02:00:00', 'walk_in', '', [[$this->dress, 1]]);
        $this->sale('2026-12-05 02:00:00', 'walk_in', '', [[$this->dress, 9]], status: 'cancelled');
    }

    public function test_best_sellers_follow_the_period_that_was_asked(): void
    {
        $report = $this->report(['sections' => ['products_sold'], 'period' => 'this_month']);

        $this->assertSame('Best sellers, Dec 1 to 14, 2026', $report['title']);
        $this->assertSame([['Synthetic Tote', 'Bags', 4, 200.0], ['Synthetic Floral', 'Dresses', 3, 300.0]], $this->values($report));
        $this->assertSame(['Total', '', 7, 500.0], array_column($report['sections'][0]['total'], 0));
    }

    public function test_any_dates_can_be_chosen_and_follow_philippine_days(): void
    {
        $report = $this->report(['sections' => ['sales_by_day'], 'period' => '2026-12-01 to 2026-12-10']);
        $this->assertSame('Sales by day, Dec 1 to 10, 2026', $report['title']);
        $this->assertSame([['Thu, Dec 3', 1, 250.0], ['Thu, Dec 10', 1, 150.0]], $this->values($report));

        $this->assertSame([['Mon, Dec 14', 1, 100.0]], $this->values($this->report(['sections' => ['sales_by_day'], 'period' => 'today'])));
    }

    public function test_channels_are_compared_side_by_side(): void
    {
        $this->assertSame(
            [['Walk-in', 1, 250.0, 50.0], ['Facebook', 1, 100.0, 20.0], ['TikTok', 1, 150.0, 30.0]],
            $this->values($this->report(['sections' => ['sales_by_channel'], 'period' => 'this_month'])),
        );
    }

    public function test_a_report_can_be_limited_to_a_category_and_a_channel(): void
    {
        $dresses = $this->report(['sections' => ['sales_totals', 'unpaid'], 'period' => 'this_month', 'words' => ['dresses']]);
        $this->assertSame('Sales summary and unpaid sales (dresses), Dec 1 to 14, 2026', $dresses['title']);
        $this->assertSame([['Total sales', 300.0], ['Number of sales', 2], ['Average sale', 150.0], ['Pieces sold', 3]], $this->values($dresses));
        $this->assertStringContainsString('not limited to dresses', $dresses['sections'][1]['scope']);

        $tiktok = $this->report(['sections' => ['products_sold'], 'period' => 'this_month', 'channel' => 'TikTok']);
        $this->assertSame([['Synthetic Tote', 'Bags', 3, 150.0]], $this->values($tiktok));
    }

    public function test_sold_products_still_count_after_they_are_archived(): void
    {
        $this->dress->delete();

        $this->assertSame(300.0, $this->values($this->report(['sections' => ['sales_totals'], 'period' => 'this_month', 'words' => ['dress']]))[0][1]);
    }

    public function test_two_periods_are_compared(): void
    {
        $fair = $this->report(['sections' => ['sales_totals'], 'period' => 'this_month', 'compare_with' => 'previous']);
        $this->assertSame('Sales summary, Dec 1 to 14, 2026 vs Nov 1 to 14, 2026', $fair['title']);
        $this->assertSame(['Total sales', 500.0, 100.0, 400.0, 400.0], $this->values($fair)[0]);

        $this->assertSame('November 2026', $this->report(['sections' => ['sales_totals'], 'period' => 'this_month', 'compare_with' => 'last_month'])['compared_with']);
        $products = $this->report(['sections' => ['products_sold'], 'period' => 'this_month', 'compare_with' => 'last_month']);
        $this->assertSame(['Synthetic Tote', 'Bags', 4, 200.0, 0, 4.0, '-'], $this->values($products)[0]);
    }

    public function test_stock_sections_list_only_what_they_say(): void
    {
        $low = $this->report(['sections' => ['low_stock']]);
        $this->assertSame('Low stock, Dec 14, 2026', $low['title']);
        $this->assertSame([['Synthetic Tote', 'Bags', 1, 2, 4, 50.0]], $this->values($low));

        $this->assertSame(['Synthetic Scarf'], array_column($this->values($this->report(['sections' => ['products_not_sold'], 'period' => 'this_month'])), 0));
        $this->assertSame(10, array_column($this->report(['sections' => ['stock_list']])['sections'][0]['total'], 0)[2]);
    }

    public function test_unpaid_sales_never_show_the_buyer(): void
    {
        $made = $this->make(['sections' => ['unpaid'], 'format' => 'excel']);
        $report = $this->report(['sections' => ['unpaid']]);

        $this->assertSame([['SYN-2', 'Dec 10, 2026', 'TikTok', 150.0, 50.0, 100.0]], $this->values($report));
        $this->assertStringNotContainsString('Fictional Buyer', json_encode($report).json_encode($made));
        // Gemini gets the total balance, not a single sale.
        $this->assertStringNotContainsString('SYN-2', json_encode($made['facts']));
        $this->assertEquals(100, $made['facts']['contains'][0]['total']['Balance']);
        $this->assertSame('get_unpaid', $made['lookup']);
    }

    public function test_checked_notes_are_printed_in_both_formats_and_hidden_in_the_link(): void
    {
        $notes = ['Synthetic Tote sold 4 pieces, so restock it first.', 'TikTok brought ₱150.00; post the Synthetic Floral there too.'];

        foreach (['pdf', 'excel'] as $format) {
            $made = $this->make(['sections' => ['products_sold', 'sales_by_channel'], 'period' => 'this_month', 'format' => $format, 'with_notes' => true, 'notes' => $notes]);
            $this->assertFalse($made['needs_notes']);
            $this->assertSame($notes, $made['facts']['notes_in_the_file']);
            $this->assertStringNotContainsString('Tote', urldecode($made['file']['url']));
            $this->get($made['file']['url'])->assertOk();
        }

        parse_str((string) parse_url($made['file']['url'], PHP_URL_QUERY), $query);
        $builder = app(AssistantReportBuilder::class);
        $report = [...$this->report(['sections' => ['low_stock']]), 'notes' => $builder->openNotes($query['notes'])];
        $this->assertSame(['items' => $notes, 'written' => 'Dec 14, 2026, 3:00 PM'], $report['notes']);
        $this->assertSame(['Summary', 'Low stock'], array_map(fn ($sheet): string => $sheet->title(), (new ReportWorkbook($report))->sheets()));

        $html = view('reports.exports.custom-report', ['report' => $report, 'charts' => [], 'generatedAt' => CarbonImmutable::now('Asia/Manila')])->render();
        $this->assertStringContainsString('Written by AI from the figures in this file on Dec 14, 2026, 3:00 PM', $html);
        $this->assertStringContainsString(e($notes[0]), $html);
    }

    public function test_a_note_may_quote_a_heading_and_a_period_is_never_compared_with_itself(): void
    {
        $notes = ['Synthetic Tote sold 4 pieces in the last 30 days and has 1 left.', 'Show Synthetic Tote first in your posts.'];
        $this->assertSame($notes, $this->make(['sections' => ['low_stock'], 'with_notes' => true, 'notes' => $notes])['facts']['notes_in_the_file']);

        $this->assertNull($this->report(['sections' => ['sales_totals'], 'period' => 'last_month', 'compare_with' => 'last_month'])['compared_with']);
    }

    public function test_a_plain_report_asked_with_advice_becomes_one_that_can_hold_it(): void
    {
        foreach (['sales' => 'sales_by_day', 'stock' => 'stock_list', 'overview' => 'unpaid'] as $name => $section) {
            $made = $this->make(['report' => $name, 'period' => 'this_month', 'with_notes' => true]);
            $this->assertTrue($made['needs_notes']);
            $this->assertStringContainsString($section, urldecode($made['file']['url']));

            $plain = $this->make(['report' => $name, 'period' => 'this_month', 'with_notes' => false]);
            $this->assertFalse($plain['needs_notes']);
            $this->assertStringStartsWith('None.', $plain['facts']['notes_in_the_file']);
        }
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('changes')]
    public function test_a_change_keeps_everything_that_was_not_named(array $first, array $changes, string $title, array $expected): void
    {
        $file = $this->make($first)['file'];
        $made = app(AssistantChatFileMaker::class)->change($file, $changes, CarbonImmutable::now('Asia/Manila'));

        $this->assertSame($title, $made['file']['name']);
        $this->assertSame($expected, array_intersect_key($made['file']['options'], $expected));
        $this->assertStringContainsString($file['name'], $made['facts']['changed_from']);
        $this->get($made['file']['url'])->assertOk();
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string, array<string, mixed>}> */
    public static function changes(): array
    {
        $compared = ['sections' => ['sales_totals', 'products_sold'], 'period' => 'this_month', 'compare_with' => 'last_month'];

        return [
            'only the format' => [$compared, ['format' => 'excel'], 'Sales summary and best sellers, Dec 1 to 14, 2026 vs November 2026', ['format' => 'excel', 'sections' => ['sales_totals', 'products_sold']]],
            'one more part' => [['sections' => ['low_stock']], ['add_sections' => ['products_sold']], 'Low stock and best sellers, Dec 1 to 14, 2026', ['sections' => ['low_stock', 'products_sold']]],
            'one part less' => [$compared, ['remove_sections' => ['sales_totals']], 'Best sellers, Dec 1 to 14, 2026 vs November 2026', ['sections' => ['products_sold'], 'compare_with' => 'last_month']],
            'another period keeps comparing' => [$compared, ['period' => 'last_month'], 'Sales summary and best sellers, November 2026 vs October 2026', ['period' => 'last_month', 'compare_with' => 'previous']],
            'one category' => [['sections' => ['products_sold']], ['words' => ['dress']], 'Best sellers (dress), Dec 1 to 14, 2026', ['words' => ['dress']]],
            'all products again' => [['sections' => ['products_sold'], 'words' => ['dress'], 'channel' => 'walk_in'], ['words' => [], 'channel' => 'all'], 'Best sellers, Dec 1 to 14, 2026', ['words' => [], 'channel' => null]],
            'the plain sales report stays itself' => [['report' => 'sales', 'period' => 'this_month'], ['period' => 'last_month'], 'Sales report, November 2026', ['report' => 'sales', 'period' => 'last_month']],
            'the plain sales report with more in it' => [['report' => 'sales', 'period' => 'last_month'], ['add_sections' => ['low_stock']], 'Store report, November 2026', ['report' => 'custom', 'sections' => ['sales_totals', 'sales_by_day', 'products_sold', 'low_stock'], 'period' => 'last_month']],
            'the overview in Excel' => [['report' => 'overview'], ['format' => 'excel'], 'Store report, Dec 14, 2026', ['format' => 'excel', 'period' => 'today']],
            'the overview in Word' => [['report' => 'overview'], ['format' => 'word'], 'Store report, Dec 14, 2026', ['format' => 'word', 'period' => 'today']],
        ];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('refusedChanges')]
    public function test_a_change_that_cannot_be_made_is_said_plainly(array $changes, string $reason): void
    {
        $file = $this->make(['sections' => ['low_stock']])['file'];
        $made = app(AssistantChatFileMaker::class)->change($file, $changes, CarbonImmutable::now('Asia/Manila'));

        $this->assertNull($made['file']);
        $this->assertStringContainsString($reason, $made['facts']['error']);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function refusedChanges(): array
    {
        return [
            'nothing' => [['format' => 'pdf'], 'changes nothing'],
            'a period for stock now' => [['period' => 'last_month'], 'right now'],
            'no part left' => [['remove_sections' => ['low_stock']], 'at least one part'],
            'an unknown part' => [['add_sections' => ['customers']], 'Choose sections'],
            'an unknown format' => [['format' => 'csv'], 'PDF, Excel or Word'],
        ];
    }

    public function test_notes_stay_when_the_figures_stay_and_are_written_again_when_they_change(): void
    {
        $notes = ['Synthetic Tote sold 4 pieces, so restock it first.', 'Show Synthetic Tote first in your posts.'];
        $file = $this->make(['sections' => ['products_sold'], 'period' => 'this_month', 'with_notes' => true, 'notes' => $notes])['file'];
        $change = fn (array $changes): array => app(AssistantChatFileMaker::class)->change($file, $changes, CarbonImmutable::now('Asia/Manila'));

        $this->assertSame($notes, $change(['format' => 'excel'])['facts']['notes_in_the_file']);

        $lastMonth = $change(['period' => 'last_month']);
        $this->assertTrue($lastMonth['needs_notes']);
        $this->assertStringContainsString('Call change_last_file again', $lastMonth['facts']['notes_in_the_file']);

        $without = $change(['with_notes' => false]);
        $this->assertFalse($without['lacks_notes']);
        $this->assertStringNotContainsString('notes=', $without['file']['url']);
    }

    /** @param list<mixed> $notes */
    #[DataProvider('refusedNotes')]
    public function test_notes_that_cannot_be_trusted_stay_out_of_the_file(array $notes, string $reason): void
    {
        $arguments = ['sections' => ['products_sold', 'unpaid'], 'period' => 'this_month', 'with_notes' => true, 'notes' => $notes];
        $made = $this->make($arguments);

        $this->assertTrue($made['needs_notes']);
        $this->assertStringContainsString($reason, $made['facts']['notes_in_the_file']);
        $this->assertStringNotContainsString('notes=', $made['file']['url']);

        $last = app(AssistantChatFileMaker::class)->make(['report' => 'custom', 'format' => 'pdf', ...$arguments], CarbonImmutable::now('Asia/Manila'), canWriteNotes: false);
        $this->assertFalse($last['needs_notes']);
        $this->assertStringContainsString('left out', $last['facts']['notes_in_the_file']);
        $this->assertStringNotContainsString('notes=', $last['file']['url']);
    }

    /** @return array<string, array{list<mixed>, string}> */
    public static function refusedNotes(): array
    {
        $good = 'Synthetic Tote sold 4 pieces, so restock it first.';

        return [
            'a wrong figure' => [[$good, 'Synthetic Floral sold 25 pieces.'], '25'],
            'a wrong amount' => [[$good, 'Total sales reached ₱9,999.00.'], '9,999.00'],
            'an amount only arithmetic reaches' => [[$good, 'Total sales reached ₱550.00.'], '550.00'],
            'a figure of another product' => [[$good, 'Synthetic Floral brought ₱200.00.'], '200.00'],
            'a small wrong count' => [[$good, 'Synthetic Floral: 6 sold.'], '6'],
            'a number in words' => [[$good, 'Synthetic Floral sold three pieces.'], 'three'],
            'advice for any store' => [[$good, 'Regularly audit your stock levels.'], 'too general'],
            'a single note' => [[$good], '2 to 4 notes'],
            'a link' => [[$good, 'See https://example.test for more.'], 'plain text'],
            'profit' => [[$good, 'Your profit on the Tote is good.'], 'no cost or profit'],
            'not text' => [[$good, ['x']], '2 to 4 notes'],
        ];
    }

    public function test_the_main_points_agree_with_the_sections(): void
    {
        $points = $this->report([
            'sections' => ['sales_totals', 'sales_by_day', 'sales_by_channel', 'products_sold', 'products_not_sold', 'low_stock', 'unpaid'],
            'period' => 'this_month', 'compare_with' => 'last_month',
        ])['points'];

        $this->assertSame([
            'Total sales: ₱500.00 from 3 sales (7 pieces).',
            '₱400.00 more (400%) than November 2026, but the periods are not equally long: 14 and 30 days.',
            'Strongest day: Thu, Dec 3, with ₱250.00.',
            'Walk-in brought in the most: ₱250.00, 50% of sales.',
            'Best seller: Synthetic Tote, 4 pieces.',
            '1 product in stock had no sale, worth ₱120.00 at selling price.',
            '1 product is low on stock.',
            '₱100.00 is still unpaid, from 1 sale.',
        ], $points);
        $this->assertSame(['Nothing was sold in this period.'], $this->report(['sections' => ['sales_totals', 'products_sold'], 'period' => 'month:2025-02'])['points']);
    }

    public function test_ties_name_every_winner_and_long_periods_are_grouped_by_month(): void
    {
        $this->sale('2026-10-05 02:00:00', 'walk_in', '', [[$this->dress, 1]]);
        $report = $this->report(['sections' => ['sales_by_day'], 'period' => '2026-09-01 to 2026-11-30']);

        $this->assertSame('Sales by month, Sep 1 to Nov 30, 2026', $report['title']);
        $this->assertSame('Sales by month', $report['sections'][0]['title']);
        $this->assertSame(['Strongest months: Oct 2026 and Nov 2026, with ₱100.00 each.'], $report['points']);
    }

    public function test_a_longer_excel_report_starts_with_its_main_points(): void
    {
        $sheets = (new ReportWorkbook($this->report(['sections' => ['low_stock', 'unpaid']])))->sheets();

        $this->assertSame(['Summary', 'Low stock', 'Unpaid sales'], array_map(fn ($sheet): string => $sheet->title(), $sheets));
        $this->assertContains(['•  1 product is low on stock.'], $sheets[0]->array());
        $this->assertCount(1, (new ReportWorkbook($this->report(['sections' => ['low_stock']])))->sheets());
    }

    public function test_the_card_and_the_reply_facts_come_from_the_finished_file(): void
    {
        $made = $this->make(['sections' => ['products_sold'], 'period' => 'this_month', 'words' => ['dress']]);

        $this->assertSame('Best sellers (dress), Dec 1 to 14, 2026', $made['file']['name']);
        $this->assertSame($made['file']['name'], $made['facts']['title']);
        $this->assertSame('dress', $made['facts']['limited_to']);
        // Gemini is told in words when a file compares nothing, so it cannot claim otherwise.
        $this->assertStringContainsString('no comparison', $made['facts']['compared_with']);
        $this->assertSame('November 2026', $this->make(['sections' => ['products_sold'], 'period' => 'this_month', 'compare_with' => 'last_month'])['facts']['compared_with']);
        $this->assertNull($this->report(['sections' => ['products_sold'], 'period' => 'this_month', 'compare_with' => 'none'])['compared_with']);
        $this->assertSame('Synthetic Floral', $made['facts']['contains'][0]['first_rows'][0]['Product']);
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('everyReport')]
    public function test_every_section_opens_in_every_format(array $arguments): void
    {
        foreach (['pdf' => 'application/pdf', 'excel' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'word' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'] as $format => $type) {
            $this->get($this->make([...$arguments, 'format' => $format])['file']['url'])->assertOk()->assertHeader('content-type', $type)
                ->assertHeader('cache-control', 'no-store, private');
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function everyReport(): array
    {
        $sections = array_keys(AssistantReportBuilder::SECTIONS);

        return [
            'all sections' => [['sections' => $sections, 'period' => 'this_month']],
            'all compared and limited' => [['sections' => $sections, 'period' => 'this_year', 'compare_with' => 'last_year', 'words' => ['dress'], 'channel' => 'online']],
            'nothing sold' => [['sections' => $sections, 'period' => 'month:2025-02', 'compare_with' => 'previous']],
        ];
    }

    public function test_the_link_keeps_the_same_dates_later_and_only_works_for_its_owner(): void
    {
        $url = $this->make(['sections' => ['sales_totals'], 'period' => 'this_month', 'compare_with' => 'previous'])['file']['url'];
        $this->assertStringContainsString('period=2026-12-01%3A2026-12-14', $url);
        $this->assertStringContainsString('compare_with=2026-11-01%3A2026-11-14', $url);

        $this->get(str_replace('sales_totals', 'unpaid', $url))->assertForbidden();
        $this->actingAs($this->user('store_owner', 'other-owner@example.test'))->get($url)->assertForbidden();
        $this->actingAs($this->user('cashier', 'cashier-report@example.test'))->get($url)->assertForbidden();
    }

    public function test_a_product_name_never_becomes_an_excel_formula(): void
    {
        $this->bag->update(['product_name' => '=1+1']);
        $path = 'report-builder-test.xlsx';
        Excel::store(new ReportWorkbook($this->report(['sections' => ['low_stock']])), $path, 'local');
        $file = storage_path('app/private/'.$path);
        $sheet = IOFactory::load($file)->getActiveSheet();
        unlink($file);

        $this->assertSame('Low stock', $sheet->getTitle());
        $this->assertSame('=1+1', $sheet->getCell('A6')->getValue());
        $this->assertSame('s', $sheet->getCell('A6')->getDataType());
        $this->assertEquals(1, $sheet->getCell('C6')->getValue());
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('impossible')]
    public function test_an_impossible_report_is_refused_with_a_reason(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->report($arguments);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function impossible(): array
    {
        return [
            'no sections' => [['sections' => []]],
            'customers' => [['sections' => ['customers']]],
            'unknown channel' => [['sections' => ['sales_totals'], 'channel' => 'Shopee']],
            'no such product' => [['sections' => ['sales_totals'], 'words' => ['spaceship']]],
            'future dates' => [['sections' => ['sales_totals'], 'period' => '2027-01-01 to 2027-01-31']],
            'reversed dates' => [['sections' => ['sales_totals'], 'period' => '2026-12-10 to 2026-12-01']],
            'impossible date' => [['sections' => ['sales_totals'], 'period' => '2026-02-01 to 2026-02-31']],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function report(array $arguments): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $builder = app(AssistantReportBuilder::class);

        return $builder->build($builder->specFrom($arguments, $now), $now);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function make(array $arguments): array
    {
        return app(AssistantChatFileMaker::class)->make(['report' => 'custom', 'format' => 'pdf', ...$arguments], CarbonImmutable::now('Asia/Manila'));
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<list<mixed>>
     */
    private function values(array $report): array
    {
        return array_map(fn (array $row): array => array_column($row, 0), $report['sections'][0]['rows']);
    }

    private function user(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic person', 'email' => $email, 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role, 'profile_image' => '', 'status' => 'active',
        ]);
    }

    private function product(string $name, string $category, float $price, int $quantity): Product
    {
        return Product::query()->create([
            'product_code' => 'SYN-P'.++$this->sequence, 'product_name' => $name, 'category_id' => Category::query()->create(['category_name' => $category, 'status' => 'active'])->id,
            'description' => '', 'collection_date' => '2026-01-05', 'price' => $price, 'quantity' => $quantity, 'low_stock_threshold' => 2, 'image' => '',
            'status' => 'active', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
    }

    /** @param list<array{Product, int}> $items */
    private function sale(string $utc, string $type, string $platform, array $items, ?float $paid = null, string $status = 'paid'): void
    {

        $number = DB::table('tbl_sales_transactions')->count() + 1;
        $total = array_sum(array_map(fn (array $item): float => (float) $item[0]->price * $item[1], $items));
        $sale = DB::table('tbl_sales_transactions')->insertGetId([
            'transaction_no' => 'SYN-'.$number, 'sale_type' => $type, 'online_platform' => $platform, 'customer_name' => 'Fictional Buyer', 'customer_contact' => '0000000000',
            'delivery_address' => '1 Hidden Street', 'total_amount' => $total, 'payment_status' => $paid === null ? $status : 'partially_paid', 'recorded_by' => $this->owner->id, 'transaction_date' => $utc,
        ]);

        foreach ($items as [$product, $quantity]) {
            DB::table('tbl_sales_transaction_items')->insert(['transaction_id' => $sale, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $product->price, 'subtotal' => (float) $product->price * $quantity]);
        }

        if ($paid !== null) {
            DB::table('tbl_unpaid_payments')->insert(['transaction_id' => $sale, 'amount_paid' => $paid, 'balance' => $total - $paid, 'status' => 'pending', 'updated_by' => $this->owner->id]);
        }
    }
}
