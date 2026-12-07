<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssistantToolRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssistantToolRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_inventory_before_recording_began_returns_no_pdf_link(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'Asia/Manila'));
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-12-02 14:00:00']);
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);

        $result = app(AssistantToolRegistry::class)->execute('assistant_report', [
            'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products'], 'as_of' => '2026-12-01',
        ]);

        $this->assertSame('clarification', $result['answer']['status']);
        $this->assertStringContainsString('2026-12-03', $result['answer']['message']);
        $this->assertArrayNotHasKey('download', $result['answer']);
    }

    public function test_declarations_and_validation_share_an_exact_read_only_scope(): void
    {
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);
        $registry = app(AssistantToolRegistry::class);
        $this->assertSame(['inventory_totals'], $registry->reportSectionsForVerifiedTopic('inventory_summary'));
        $this->assertSame(['unpaid_balances'], $registry->reportSectionsForVerifiedTopic('unpaid_summary'));
        $this->assertSame(['activity_today'], $registry->reportSectionsForVerifiedTopic('current_activity'));
        $this->assertSame(['store_signals'], $registry->reportSectionsForVerifiedTopic('store_signals'));
        $this->assertNull($registry->reportSectionsForVerifiedTopic('sales_summary'));
        $declarations = $registry->declarations();

        $this->assertContains('sales_summary', array_column($declarations, 'name'));
        $this->assertContains('store_signals', array_column($declarations, 'name'));
        $this->assertContains('latest_unpaid_sale', array_column($declarations, 'name'));
        $salesDeclaration = collect($declarations)->firstWhere('name', 'sales_summary');
        $unpaidDeclaration = collect($declarations)->firstWhere('name', 'unpaid_aggregate');
        $inventoryDeclaration = collect($declarations)->firstWhere('name', 'inventory_summary');
        $bestSellerDeclaration = collect($declarations)->firstWhere('name', 'best_sellers');
        $adjustmentDeclaration = collect($declarations)->firstWhere('name', 'adjustment_totals');
        $pdfDeclaration = collect($declarations)->firstWhere('name', 'sales_report_pdf');
        $storePdfDeclaration = collect($declarations)->firstWhere('name', 'store_overview_pdf');
        $reportDeclaration = collect($declarations)->firstWhere('name', 'assistant_report');
        $this->assertSame(['period', 'metric_evidence', 'period_evidence'], $salesDeclaration['parameters']['required']);
        $this->assertSame('string', $salesDeclaration['parameters']['properties']['metric_evidence']['type']);
        $this->assertContains('specific_date', $salesDeclaration['parameters']['properties']['period']['enum']);
        $this->assertArrayHasKey('date', $salesDeclaration['parameters']['properties']);
        $this->assertArrayNotHasKey('period', $unpaidDeclaration['parameters']['properties']);
        $this->assertArrayNotHasKey('period', $inventoryDeclaration['parameters']['properties']);
        $this->assertStringContainsString('Current snapshot', $unpaidDeclaration['description']);
        $this->assertStringContainsString('No historical period', $inventoryDeclaration['description']);
        $this->assertSame(['metric_evidence'], $bestSellerDeclaration['parameters']['required']);
        $this->assertSame(['kind', 'metric_evidence'], $adjustmentDeclaration['parameters']['required']);
        $this->assertSame('string', $bestSellerDeclaration['parameters']['properties']['period']['type']);
        $this->assertSame(['period', 'metric_evidence', 'period_evidence', 'format_evidence'], $pdfDeclaration['parameters']['required']);
        $this->assertContains('specific_date', $pdfDeclaration['parameters']['properties']['period']['enum']);
        $this->assertArrayHasKey('date', $pdfDeclaration['parameters']['properties']);
        $this->assertSame(['metric_evidence', 'format_evidence'], $storePdfDeclaration['parameters']['required']);
        $this->assertSame(['format', 'sections', 'metric_evidence'], $reportDeclaration['parameters']['required']);
        $this->assertSame('array', $reportDeclaration['parameters']['properties']['sections']['type']);
        $this->assertArrayHasKey('as_of', $reportDeclaration['parameters']['properties']);
        $this->assertTrue($registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products']])['valid']);
        $this->assertTrue($registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['low_stock']])['local_only']);
        $this->assertTrue($registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments', 'damaged_adjustments']])['valid']);
        $this->assertTrue($registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['store_signals']])['valid']);
        $this->assertSame('unsupported_scope', $registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['store_signals'], 'as_of' => '2026-12-01'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('assistant_report', ['format' => 'docx', 'sections' => ['low_stock']])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['low_stock'], 'customer' => 'Synthetic'])['reason']);
        $this->assertTrue($registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['low_stock'], 'as_of' => '2026-12-01'])['valid']);
        $this->assertSame('unsupported_scope', $registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['unpaid_balances'], 'as_of' => '2026-12-01'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('assistant_report', ['format' => 'pdf', 'sections' => ['stock_adjustments'], 'as_of' => '2026-12-01'])['reason']);
        $this->assertTrue($registry->validate('store_overview_pdf', [])['valid']);
        $this->assertTrue($registry->validate('store_overview_pdf', [])['local_only']);
        $this->assertSame('unsupported_scope', $registry->validate('store_overview_pdf', ['period' => 'last_month'])['reason']);
        $this->assertTrue($registry->validate('sales_report_pdf', ['period' => 'last_month'])['valid']);
        $this->assertTrue($registry->validate('sales_report_pdf', ['period' => 'last_month'])['local_only']);
        $this->assertTrue($registry->validate('sales_report_pdf', ['period' => 'specific_date', 'date' => '2026-11-25'])['valid']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_report_pdf', ['period' => 'specific_date'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_report_pdf', ['period' => 'specific_date', 'date' => '2026-02-29'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_report_pdf', ['period' => 'last_month', 'customer' => 'Synthetic'])['reason']);
        $this->assertTrue($registry->validate('best_sellers', [])['valid']);
        $this->assertTrue($registry->validate('best_sellers', ['period' => 'this_month'])['valid']);
        $this->assertSame('unsupported_argument', $registry->validate('best_sellers', ['period' => 'someday'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('best_sellers', ['period' => 'this_month', 'category' => 'tops'])['reason']);
        $this->assertTrue($registry->validate('sales_summary', ['period' => 'yesterday'])['valid']);
        $this->assertTrue($registry->validate('store_signals', [])['valid']);
        $this->assertTrue($registry->validate('store_signals', [])['local_only']);
        $this->assertSame('unsupported_scope', $registry->validate('store_signals', ['period' => 'last_month'])['reason']);
        $this->assertTrue($registry->validate('sales_summary', ['period' => 'specific_date', 'date' => '2026-11-25'])['valid']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', ['period' => 'specific_date'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', ['period' => 'yesterday', 'date' => '2026-11-25'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', ['period' => 'specific_date', 'date' => '2026-02-29'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', ['period' => 'yesterday', 'customer' => 'Fictional'])['reason']);
        $this->assertSame('unsupported_scope', $registry->validate('sales_summary', [])['reason']);
        $this->assertSame('unsupported_argument', $registry->validate('sales_summary', ['period' => '2030'])['reason']);
        $this->assertSame('unknown_tool', $registry->validate('delete_sale', [])['reason']);
        $this->assertTrue($registry->validate('latest_unpaid_sale', [])['local_only']);
        $this->assertTrue($registry->validate('adjustment_totals', ['kind' => 'damaged', 'period' => 'today'])['local_only']);
        $this->assertTrue($registry->validate('adjustment_totals', ['kind' => 'damaged'])['local_only']);
        $this->assertSame('unsupported_argument', $registry->validate('adjustment_totals', ['kind' => 'unknown'])['reason']);
    }

    public function test_tool_execution_requires_active_owner_and_both_sharing_consents(): void
    {
        config(['services.gemini.allow_conversation' => false, 'services.gemini.allow_store_data' => false]);
        $registry = app(AssistantToolRegistry::class);
        $this->assertSame('owner_required', $registry->validate('inventory_summary', [])['reason']);

        $this->actingAs($this->owner());
        $this->assertSame('sharing_disabled', $registry->validate('inventory_summary', [])['reason']);

        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);
        $answer = $registry->execute('unpaid_aggregate', []);
        $this->assertSame('answered', $answer['answer']['status']);
        $this->assertSame('unpaid_summary', $answer['answer']['sources'][0]['type']);
        $this->assertFalse($answer['local_only']);
    }

    public function test_requested_time_must_match_each_tools_actual_capability(): void
    {
        $registry = app(AssistantToolRegistry::class);

        $this->assertTrue($registry->supportsRequestedTime('unpaid_aggregate', [], 'current'));
        $this->assertFalse($registry->supportsRequestedTime('unpaid_aggregate', [], 'last_week'));
        $this->assertFalse($registry->supportsRequestedTime('inventory_summary', [], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('best_sellers', [], 'this_month'));
        $this->assertTrue($registry->supportsRequestedTime('best_sellers', [], 'all_time'));
        $this->assertTrue($registry->supportsRequestedTime('best_sellers', ['period' => 'this_month'], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('best_sellers', ['period' => 'last_month'], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('best_sellers', ['period' => 'last_month'], 'all_time'));
        $this->assertTrue($registry->supportsRequestedTime('adjustment_totals', ['kind' => 'damaged'], 'all_time'));
        $this->assertFalse($registry->supportsRequestedTime('adjustment_totals', ['kind' => 'damaged'], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('adjustment_totals', ['kind' => 'damaged', 'period' => 'last_month'], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('collection_dates', [], 'fixed_recent'));
        $this->assertTrue($registry->supportsRequestedTime('recent_activity', ['period' => 'today'], 'today'));
        $this->assertFalse($registry->supportsRequestedTime('recent_activity', ['period' => 'today'], 'last_week'));
        $this->assertTrue($registry->supportsRequestedTime('sales_summary', ['period' => 'last_month'], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('store_signals', [], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('store_signals', [], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('sales_summary', ['period' => 'specific_date', 'date' => '2026-11-25'], 'specific_date'));
        $this->assertTrue($registry->supportsRequestedTime('sales_report_pdf', ['period' => 'specific_date', 'date' => '2026-11-25'], 'specific_date'));
        $this->assertFalse($registry->supportsRequestedTime('sales_summary', ['period' => 'this_month'], 'last_month'));
        $this->assertFalse($registry->supportsRequestedTime('sales_summary', ['period' => 'this_month'], 'vague_or_comparison'));
        $this->assertTrue($registry->supportsRequestedTime('sales_report_pdf', ['period' => 'last_month'], 'last_month'));
        $this->assertFalse($registry->supportsRequestedTime('sales_report_pdf', ['period' => 'last_month'], 'this_month'));
        $this->assertTrue($registry->supportsRequestedTime('store_overview_pdf', [], 'current'));
        $this->assertFalse($registry->supportsRequestedTime('store_overview_pdf', [], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals']], 'current'));
        $this->assertFalse($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals']], 'last_month'));
        $this->assertTrue($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['sales_today', 'activity_today']], 'today'));
        $this->assertFalse($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals']], 'today'));
        $this->assertTrue($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['stock_adjustments', 'damaged_adjustments']], 'all_time'));
        $this->assertFalse($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['stock_adjustments']], 'current'));
        $this->assertFalse($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['stock_adjustments']], 'this_month'));
        $this->assertFalse($registry->supportsRequestedTime('assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments']], 'all_time'));
    }

    public function test_period_ranking_reports_an_empty_verified_period_without_using_all_time_sales(): void
    {
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);

        $answer = app(AssistantToolRegistry::class)->execute(
            'best_sellers', ['period' => 'last_month'], CarbonImmutable::parse('2026-11-15', 'Asia/Manila'),
        );

        $this->assertSame('No recorded paid sales to rank for October 2026.', $answer['answer']['message']);
        $this->assertSame('best_sellers', $answer['answer']['sources'][0]['type']);
        $this->assertSame([], $answer['facts']['best_sellers']);
    }

    public function test_adjustment_tool_without_period_returns_all_recorded_time(): void
    {
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);

        $result = app(AssistantToolRegistry::class)->execute('adjustment_totals', ['kind' => 'damaged']);

        $this->assertSame('answered', $result['answer']['status']);
        $this->assertStringContainsString('all time', $result['answer']['message']);
        $this->assertTrue($result['local_only']);
    }

    public function test_local_only_skills_expose_aggregate_facts_and_freshness_without_changing_local_wording(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));
        $this->actingAs($this->owner());
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => true]);
        $registry = app(AssistantToolRegistry::class);

        $activity = $registry->execute('recent_activity', ['period' => 'today']);

        $this->assertFalse($activity['local_only']);
        $this->assertSame('2026-12-07', $activity['facts']['current_activity']['date']);
        $this->assertSame(['current_activity' => '2026-12-07'], $activity['facts']['as_of']);
        $this->assertStringContainsString('Recorded store activity for December 7, 2026', $activity['answer']['message']);
        $this->assertStringNotContainsString('current_activity', $activity['answer']['message']);

        $stock = $registry->execute('adjustment_totals', ['kind' => 'stock', 'period' => 'last_month']);

        $this->assertTrue($stock['local_only']);
        $this->assertSame('monthly', $stock['facts']['stock_adjustments']['period']);
        $this->assertSame('2026-11-01', $stock['facts']['stock_adjustments']['period_start']);
        $this->assertSame(['stock_adjustments' => '2026-12-07'], $stock['facts']['as_of']);
        $this->assertArrayNotHasKey('damaged_adjustments', $stock['facts']);

        $damaged = $registry->execute('adjustment_totals', ['kind' => 'damaged']);

        $this->assertSame('all_time', $damaged['facts']['damaged_adjustments']['period']);
        $this->assertNull($damaged['facts']['damaged_adjustments']['period_start']);
        $this->assertSame(['damaged_adjustments' => '2026-12-07'], $damaged['facts']['as_of']);

        $signals = $registry->execute('store_signals', []);

        $this->assertTrue($signals['local_only']);
        $this->assertSame(['store_signals' => '2026-12-07'], $signals['facts']['as_of']);
        $this->assertSame(7, $signals['facts']['store_signals']['current_days']);
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
