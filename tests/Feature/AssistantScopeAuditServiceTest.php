<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantScopeAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AssistantScopeAuditServiceTest extends TestCase
{
    public function test_calendar_day_pdf_audit_checks_the_exact_requested_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"specific_date","time_evidence":"December 1","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"specific_date","time_evidence":"December 1","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $description = 'One exact Philippine calendar day of overall recorded sales in a PDF.';

        $valid = $service->audit('Make a PDF of sales on December 1.', 'sales_report_pdf', ['period' => 'specific_date', 'date' => '2026-12-01'], $description, null);
        $wrongDay = $service->audit('Make a PDF of sales on December 1.', 'sales_report_pdf', ['period' => 'specific_date', 'date' => '2026-12-02'], $description, null);

        $this->assertTrue($valid['covered']);
        $this->assertFalse($wrongDay['covered']);
        $this->assertFalse($wrongDay['unavailable']);
    }

    public function test_calendar_day_pdf_audit_reuses_only_a_matching_trusted_date_without_a_new_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        $reply = ['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"specific_date","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
        ]]]]];
        Http::fakeSequence()->push($reply)->push($reply)->push($reply);
        $service = app(AssistantScopeAuditService::class);
        $arguments = ['period' => 'specific_date', 'date' => '2026-12-01'];

        $matching = $service->audit('Put that in a PDF.', 'sales_report_pdf', $arguments, 'One-day sales PDF.', null,
            trustedPreviousMeasure: true, trustedPreviousPeriod: 'specific_date', trustedPreviousDate: '2026-12-01');
        $wrongPrevious = $service->audit('Put that in a PDF.', 'sales_report_pdf', $arguments, 'One-day sales PDF.', null,
            trustedPreviousMeasure: true, trustedPreviousPeriod: 'specific_date', trustedPreviousDate: '2026-12-02');
        $newDay = $service->audit('Put that in a PDF for December 2.', 'sales_report_pdf', $arguments, 'One-day sales PDF.', null,
            trustedPreviousMeasure: true, trustedPreviousPeriod: 'specific_date', trustedPreviousDate: '2026-12-01');

        $this->assertTrue($matching['covered']);
        $this->assertFalse($wrongPrevious['covered']);
        $this->assertFalse($newDay['covered']);
        Http::assertSentCount(3);
    }

    public function test_failed_time_recheck_offers_the_current_view_without_claiming_a_recent_trend(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"vague_or_comparison","time_evidence":"recntly","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['error' => ['message' => 'Synthetic outage']], 503);

        $result = app(AssistantScopeAuditService::class)->audit(
            "What's up with our inventory recntly?", 'inventory_summary', [],
            'Current aggregate inventory snapshot, without historical trend.', null,
        );

        $this->assertFalse($result['covered']);
        $this->assertFalse($result['unavailable']);
        $this->assertTrue($result['offer_ungrouped']);
        $this->assertStringContainsString('current view', $result['message']);
        $this->assertStringNotContainsString('recntly', $result['message']);
        Http::assertSentCount(2);
    }

    public function test_today_activity_audit_distinguishes_recorded_events_from_broad_business_performance(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"going on in the store","time_scope":"today","time_evidence":"today","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"today","time_evidence":"today","covered":false,"uncovered":"business doing","clarification":"Which store measure would you like to check for today?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $description = 'Recorded store activity today in Philippine time only.';

        $activity = $service->audit("What's going on in the store today?", 'recent_activity', ['period' => 'today'], $description, null);
        $performance = $service->audit('How is the business doing today?', 'recent_activity', ['period' => 'today'], $description, null);

        $this->assertTrue($activity['covered']);
        $this->assertFalse($activity['unavailable']);
        $this->assertFalse($performance['covered']);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'recorded-activity measure'));
    }

    public function test_adjustment_audit_accepts_all_time_but_rejects_a_dropped_month(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"damaged item adjustments","time_scope":"all_time","time_evidence":"all time","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"damaged item adjustments","time_scope":"last_month","time_evidence":"last month","covered":false,"uncovered":"last month","clarification":"Which supported adjustment period would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $service = app(AssistantScopeAuditService::class);
        $description = 'Damaged-item adjustment totals for all time or one supported period.';
        $allTime = $service->audit('How many damaged item adjustments all time?', 'adjustment_totals', ['kind' => 'damaged'], $description, null);
        $droppedMonth = $service->audit('How many damaged item adjustments last month?', 'adjustment_totals', ['kind' => 'damaged'], $description, null);

        $this->assertTrue($allTime['covered']);
        $this->assertFalse($droppedMonth['covered']);
        $this->assertFalse($droppedMonth['unavailable']);
        $this->assertSame('last month', $droppedMonth['uncovered']);
        Http::assertSentCount(2);
    }

    public function test_specific_day_sales_audit_checks_the_calendar_day_against_the_current_turn(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"specific_date","time_evidence":"November 25","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"specific_date","time_evidence":"November 25","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $description = 'Overall recorded sales for one exact calendar day.';

        $valid = $service->audit('Show sales on November 25', 'sales_summary', ['period' => 'specific_date', 'date' => '2026-11-25'], $description, null);
        $mismatch = $service->audit('Show sales on November 25', 'sales_summary', ['period' => 'specific_date', 'date' => '2026-11-24'], $description, null);

        $this->assertTrue($valid['covered']);
        $this->assertFalse($mismatch['covered']);
        $this->assertFalse($mismatch['unavailable']);
    }

    public function test_dated_inventory_audit_accepts_the_exact_requested_day_but_rejects_a_mismatched_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"yesterday","time_evidence":"yesterday","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"yesterday","time_evidence":"yesterday","covered":false,"uncovered":"yesterday","clarification":"That date differs from the one requested. Which day should I use?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $description = 'Recorded end-of-day inventory PDF.';
        $arguments = ['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'], 'as_of' => '2026-12-03'];

        $valid = $service->audit('Make an inventory PDF for yesterday', 'assistant_report', $arguments, $description, null);
        $mismatch = $service->audit('Make an inventory PDF for yesterday', 'assistant_report', [...$arguments, 'as_of' => '2026-12-02'], $description, null);

        $this->assertTrue($valid['covered']);
        $this->assertFalse($mismatch['covered']);
    }

    public function test_store_pdf_audit_accepts_only_the_current_whole_store_scope(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"whole store","time_scope":"current","time_evidence":"right now","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"whole store","time_scope":"last_month","time_evidence":"last month","covered":false,"uncovered":"last month","clarification":"I can prepare a current store overview PDF, but I cannot reconstruct the whole store as it was last month. Would you like the current overview?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $description = 'Current whole-store overview PDF with separately labeled periods.';

        $current = $service->audit('Make me a PDF overview of the whole store right now', 'store_overview_pdf', [], $description, null);
        $historical = $service->audit('Make me a PDF overview of the whole store last month', 'store_overview_pdf', [], $description, null);

        $this->assertTrue($current['covered']);
        $this->assertFalse($historical['covered']);
        $this->assertFalse($historical['unavailable']);
        Http::assertSentCount(2);
    }

    public function test_custom_report_audit_requires_every_requested_section_and_rejects_past_inventory(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"Products/Inventory","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"last_month","time_evidence":"last month","covered":false,"uncovered":"last month","clarification":"I cannot reconstruct inventory as it was last month. Would you like a current report?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"stock","time_scope":"current","time_evidence":"current","covered":false,"uncovered":"low-stock products","clarification":"I can include the low-stock products too. Would you like the complete current report?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $sections = ['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates']];
        $description = 'PDF containing current inventory totals, all active products, low stock and collection dates.';

        $valid = $service->audit('Make me a Products/Inventory PDF', 'assistant_report', $sections, $description, null);
        $historical = $service->audit('Make me an inventory PDF for last month', 'assistant_report', $sections, $description, null);
        $incomplete = $service->audit('PDF of current stock and low-stock products', 'assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals']], $description, null);

        $this->assertTrue($valid['covered']);
        $this->assertFalse($historical['covered']);
        $this->assertFalse($historical['unavailable']);
        $this->assertFalse($incomplete['covered']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'Several named areas together identify this report tool'));
    }

    public function test_store_signals_pdf_audit_accepts_only_the_fixed_assessment_scope(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales assessment","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales assessment","time_scope":"last_year","time_evidence":"last year","covered":false,"uncovered":"last year","clarification":"Which current store assessment would you like?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);
        $arguments = ['format' => 'pdf', 'sections' => ['store_signals']];

        $valid = $service->audit('Please make a PDF of our sales assessment.', 'assistant_report', $arguments, 'Fixed current sales assessment PDF.', null);
        $past = $service->audit('Please make a PDF of our sales assessment for last year.', 'assistant_report', $arguments, 'Fixed current sales assessment PDF.', null);

        $this->assertTrue($valid['covered']);
        $this->assertFalse($past['covered']);
        Http::assertSentCount(2);
    }

    public function test_custom_report_rechecks_a_false_clarification_for_complete_mixed_scope(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"current inventory and our stock adjustments","time_scope":"current","time_evidence":"current","covered":false,"uncovered":"stock adjustments","clarification":"What specific inventory sections would you like to include in your PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"current inventory and our stock adjustments","time_scope":"current","time_evidence":"current","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Could you make a PDF covering current inventory and our stock adjustments so I can review both?',
            'assistant_report',
            ['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates', 'stock_adjustments']],
            'A PDF of current inventory sections and all-time aggregate stock adjustments.',
            null,
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(2);
    }

    public function test_custom_report_recheck_recovers_a_multi_area_request_labeled_unspecified(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"current","time_evidence":"current","covered":false,"uncovered":"inventory","clarification":"What specific information would you like to include in your PDF report?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"current inventory and our stock adjustments","time_scope":"current","time_evidence":"current","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Could you make a PDF covering current inventory and our stock adjustments so I can review both?',
            'assistant_report',
            ['format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates', 'stock_adjustments']],
            'A PDF of current inventory sections and all-time aggregate stock adjustments.',
            null,
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(2);
    }

    public function test_custom_report_recheck_keeps_an_unscoped_pdf_request_unanswered(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"PDF","clarification":"Which store area would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"PDF","clarification":"Which store area would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Make me a PDF',
            'assistant_report',
            ['format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments']],
            'A PDF of current inventory totals and all-time stock adjustments.',
            null,
        );

        $this->assertFalse($result['covered']);
        $this->assertSame('unspecified', $result['measure']);
        Http::assertSentCount(2);
    }

    public function test_custom_report_recheck_does_not_erase_an_unsupported_detail(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory and stock adjustments","time_scope":"none","time_evidence":"","covered":false,"uncovered":"reasons","clarification":"Which aggregate adjustment information would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory and stock adjustments","time_scope":"none","time_evidence":"","covered":false,"uncovered":"reasons","clarification":"Which aggregate adjustment information would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Make a PDF with inventory and stock adjustments including reasons',
            'assistant_report',
            ['format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments']],
            'A PDF of current inventory totals and all-time aggregate stock adjustments without reasons.',
            null,
        );

        $this->assertFalse($result['covered']);
        $this->assertSame('reasons', $result['uncovered']);
        Http::assertSentCount(2);
    }

    public function test_pdf_follow_up_accepts_only_the_matching_trusted_prior_period_in_the_time_audit(): void
    {
        $auditReply = ['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"last_month","time_evidence":"last month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
        ]]]]];
        Http::fakeSequence()->push($auditReply)->push($auditReply)->push($auditReply);
        $service = app(AssistantScopeAuditService::class);

        $valid = $service->audit(
            'Can you make that a PDF?', 'sales_report_pdf', ['period' => 'last_month'],
            'One-period sales PDF.', null, trustedPreviousMeasure: true,
            trustedPreviousPeriod: 'last_month', currentTurnPeriod: null,
        );
        $mismatchedPrevious = $service->audit(
            'Can you make that a PDF?', 'sales_report_pdf', ['period' => 'last_month'],
            'One-period sales PDF.', null, trustedPreviousMeasure: true,
            trustedPreviousPeriod: 'last_week', currentTurnPeriod: null,
        );
        $changedCurrent = $service->audit(
            'Can you make that a PDF for this week?', 'sales_report_pdf', ['period' => 'last_month'],
            'One-period sales PDF.', null, trustedPreviousMeasure: true,
            trustedPreviousPeriod: 'last_month', currentTurnPeriod: 'this_week',
        );

        $this->assertTrue($valid['covered']);
        $this->assertTrue($mismatchedPrevious['unavailable']);
        $this->assertTrue($changedCurrent['unavailable']);
        Http::assertSentCount(3);
    }

    public function test_report_audit_receives_a_trusted_topic_only_for_its_exact_section(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"that","clarification":"Which store area would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $service->audit('Put that in a PDF', 'assistant_report', ['format' => 'pdf', 'sections' => ['inventory_totals']], 'Current inventory totals PDF.', null, trustedPreviousMeasure: true, trustedPreviousReportTopic: 'inventory_summary');
        $service->audit('Put that in a PDF', 'assistant_report', ['format' => 'pdf', 'sections' => ['unpaid_balances']], 'Current unpaid balances PDF.', null, trustedPreviousReportTopic: 'inventory_summary');

        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_previous_report_topic":"inventory_summary"', $requests[0]['input']);
        $this->assertStringContainsString('"trusted_previous_report_topic":null', $requests[1]['input']);
    }

    public function test_store_assessment_report_continuation_trusts_only_its_exact_section(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"that","clarification":"Which store area would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $service = app(AssistantScopeAuditService::class);
        $service->audit('Put that in a PDF', 'assistant_report', ['format' => 'pdf', 'sections' => ['store_signals']], 'Store assessment PDF.', null, trustedPreviousMeasure: true, trustedPreviousReportTopic: 'store_signals');
        $service->audit('Put that in a PDF', 'assistant_report', ['format' => 'pdf', 'sections' => ['store_signals', 'inventory_totals']], 'Store overview PDF.', null, trustedPreviousReportTopic: 'store_signals');

        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_previous_report_topic":"store_signals"', $requests[0]['input']);
        $this->assertStringContainsString('"trusted_previous_report_topic":null', $requests[1]['input']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.api_key' => 'fictional-key']);
        Http::preventStrayRequests();
    }

    public function test_direct_store_clarification_audit_keeps_a_broad_turn_measure_free(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which store area would you like to check?"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->auditDirectStoreClarification(
            "How's business been lately?", 'Which sales period would you like?', 7,
        );

        $this->assertSame(['pending' => 'store_goal', 'reply' => 'Which store area would you like to check?'], $result);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], "How's business been lately?")
            && ! str_contains($request['input'], 'PHP')
            && ! isset($request['tools']));
    }

    public function test_direct_store_clarification_sees_only_measures_compatible_with_the_given_period(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which part of the store would you like to check for last month?"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->auditDirectStoreClarification(
            'How did the store do last month?', 'Sales or inventory for last month?', 7, 'last_month',
        );

        $this->assertSame(['pending' => 'store_goal', 'reply' => 'Which part of the store would you like to check for last month?'], $result);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], '"validated_period":"last_month"')
            && str_contains($request['input'], '"name":"sales_summary"')
            && str_contains($request['input'], '"name":"best_sellers"')
            && ! str_contains($request['input'], '"name":"inventory_summary"')
            && ! str_contains($request['input'], '"name":"sales_report_pdf"')
            && str_contains($request['system_instruction'], 'Do not list example store areas'));
    }

    public function test_direct_store_clarification_audit_requires_real_current_turn_evidence(): void
    {
        Log::spy();
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"sales_period","evidence":"sales","reply":"Which period for sales totals?"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"sales_period","evidence":"total sales","reply":"Which period for those totals?"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $invented = $service->auditDirectStoreClarification("How's business been lately?", 'Which period?', 7);
        $supported = $service->auditDirectStoreClarification('Show me total sales', 'Which period?', 7);

        $this->assertNull($invented);
        $this->assertSame(['pending' => 'sales_period', 'reply' => 'Which period for those totals?'], $supported);
        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic audit rejected'
                && array_keys($context) === ['stage', 'reason', 'http_status', 'latency_ms']
                && $context['stage'] === 'direct_store_clarification_audit'
                && $context['reason'] === 'invalid_evidence_or_reply'
                && $context['http_status'] === null
                && is_int($context['latency_ms']);
        })->once();
    }

    public function test_a_missing_category_filter_is_flagged_without_retrieving_store_facts(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"covered":false,"uncovered":"jacket category","clarification":"I cannot filter low stock by jacket yet. Want the overall list?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"running low","time_scope":"none","time_evidence":""}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'What is running low in the jacket category?', 'low_stock', [],
            'Top ten low-stock products across all categories. No category filter.', null,
        );

        $this->assertSame(['covered' => false, 'unavailable' => false, 'message' => 'I cannot filter low stock by jacket yet. Want the overall list?', 'uncovered' => 'jacket category', 'offer_ungrouped' => true, 'language' => 'en', 'measure' => 'selected'], $result);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], 'jacket category')
            && ! str_contains($request['input'], 'customer_name')
            && ! str_contains($request['input'], 'total_sales'));
    }

    public function test_scope_audit_checks_entire_request_against_tools_with_different_time_capabilities(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"unpaid balances","time_scope":"vague_or_comparison","time_evidence":"over the past few days","covered":false,"uncovered":"over the past few days","clarification":"I can show the current unpaid balance, but not its change over that interval. Would you like the current total?","offer_ungrouped":true,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"units","time_scope":"last_week","time_evidence":"last week","covered":false,"uncovered":"last week","clarification":"I can show current inventory, but not the stock count from last week. Would you like the current total?","offer_ungrouped":true,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"vague_or_comparison","time_evidence":"Compare","covered":false,"uncovered":"Compare","clarification":"I can show sales for one period at a time. Which period would you like first?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $unpaid = $service->audit('How have unpaid balances changed over the past few days?', 'unpaid_aggregate', [], 'Current outstanding snapshot. No historical interval.', null);
        $inventory = $service->audit('How many units did we have last week?', 'inventory_summary', [], 'Current stock units. No historical period.', null);
        $sales = $service->audit('Compare our sales this month with last month.', 'sales_summary', ['period' => 'this_month'], 'Overall sales for one period. No comparison.', null);

        $this->assertFalse($unpaid['covered']);
        $this->assertSame('over the past few days', $unpaid['uncovered']);
        $this->assertFalse($inventory['covered']);
        $this->assertSame('last week', $inventory['uncovered']);
        $this->assertFalse($sales['covered']);
        $this->assertSame('Compare', $sales['uncovered']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'compare each requested constraint')
            && str_contains($request['system_instruction'], 'likely misspellings by meaning')
            && ! str_contains($request['input'], 'outstanding_balance'));
    }

    public function test_vague_time_cannot_turn_a_current_snapshot_into_a_historical_answer(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"measure":"selected","measure_evidence":"stok","time_scope":"vague_or_comparison","time_evidence":"latley","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"measure":"selected","measure_evidence":"stok","time_scope":"vague_or_comparison","time_evidence":"latley","covered":false,"uncovered":"latley","clarification":"I cannot verify stock changes lately. Would the current inventory summary help instead?","offer_ungrouped":true,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            "How's our stok looking latley?", 'inventory_summary', [],
            'Current aggregate product count, units and stock value. No historical period or trend.', null,
        );

        $this->assertFalse($result['covered']);
        $this->assertSame('latley', $result['uncovered']);
        $this->assertSame('I cannot verify stock changes lately. Would the current inventory summary help instead?', $result['message']);
        $this->assertTrue($result['offer_ungrouped']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'available current snapshot')
            && ! str_contains($request['input'], 'stock_value'));
    }

    public function test_a_time_scope_mismatch_blocks_a_fact_even_if_the_model_marks_the_tool_covered(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":false,"uncovered":"this month","clarification":"The all-time ranking cannot isolate this month. Would you like the overall list?","offer_ungrouped":true,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"units","time_scope":"last_week","time_evidence":"last week","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"units","time_scope":"last_week","time_evidence":"last week","covered":false,"uncovered":"last week","clarification":"I cannot verify the units from last week. Would the current stock count help?","offer_ungrouped":true,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $ranking = $service->audit('Which products sold best this month?', 'best_sellers', [], 'All-time best sellers, no period.', null);
        $inventory = $service->audit('How many units did we have last week?', 'inventory_summary', [], 'Current inventory, no history.', null);

        $this->assertFalse($ranking['covered']);
        $this->assertFalse($ranking['unavailable']);
        $this->assertSame('this month', $ranking['uncovered']);
        $this->assertFalse($inventory['covered']);
        $this->assertSame('last week', $inventory['uncovered']);
        Http::assertSentCount(4);
    }

    public function test_a_validated_best_seller_period_is_covered_only_by_the_matching_period_call(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":false,"uncovered":"this month","clarification":"This all-time ranking cannot isolate this month. Would you like the overall list?","offer_ungrouped":true,"language":"en"}',
            ]]]]]);

        $service = app(AssistantScopeAuditService::class);
        $matched = $service->audit('Which products sold best this month?', 'best_sellers', ['period' => 'this_month'], 'Paid ranking for this month.', null);
        $dropped = $service->audit('Which products sold best this month?', 'best_sellers', [], 'All-time paid ranking.', null);

        $this->assertTrue($matched['covered']);
        $this->assertFalse($dropped['covered']);
        $this->assertSame('this month', $dropped['uncovered']);
        Http::assertSentCount(3);
    }

    public function test_explicit_all_time_best_sellers_are_covered_by_the_unperioded_ranking(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"all_time","time_evidence":"all time","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":false,"uncovered":"this month","clarification":"Which supported ranking period would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $service = app(AssistantScopeAuditService::class);
        $allTime = $service->audit('Which products sold best all time?', 'best_sellers', [], 'All-time paid ranking.', null);
        $droppedMonth = $service->audit('Which products sold best this month?', 'best_sellers', [], 'All-time paid ranking.', null);

        $this->assertTrue($allTime['covered']);
        $this->assertFalse($droppedMonth['covered']);
        $this->assertSame('this month', $droppedMonth['uncovered']);
        Http::assertSentCount(2);
    }

    public function test_a_time_mismatch_uses_the_validated_time_quote_when_the_model_blames_the_wrong_span(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"units","time_scope":"last_week","time_evidence":"last week","covered":false,"uncovered":"How many units did we have","clarification":"Could you ask for current inventory instead?","offer_ungrouped":true,"language":"en"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'How many units did we have last week?', 'inventory_summary', [],
            'Current inventory, no history.', null,
        );

        $this->assertFalse($result['covered']);
        $this->assertFalse($result['unavailable']);
        $this->assertSame('last week', $result['uncovered']);
        $this->assertTrue($result['offer_ungrouped']);
        Http::assertSentCount(1);
    }

    public function test_invented_time_evidence_fails_closed(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"last_week","time_evidence":"last week","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit('Show current inventory', 'inventory_summary', [], 'Current inventory.', null);

        $this->assertTrue($result['unavailable']);
        Http::assertSentCount(1);
    }

    public function test_an_unquoted_current_label_on_a_time_free_snapshot_question_is_treated_as_no_time(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"low-stock products","time_scope":"current","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'List low-stock products', 'low_stock', [],
            'Current top ten active products at or below their stock threshold.', null,
        );

        $this->assertTrue($result['covered']);
        $this->assertFalse($result['unavailable']);
    }

    public function test_an_unquoted_current_label_still_fails_closed_when_the_turn_names_a_time(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"low-stock products","time_scope":"current","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'List low-stock products from last week', 'low_stock', [],
            'Current top ten active products at or below their stock threshold.', null,
        );

        $this->assertTrue($result['unavailable']);
    }

    public function test_a_complete_periodic_tool_call_passes_the_scope_audit(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Show sales this month', 'sales_summary', ['period' => 'this_month'],
            'Recorded sales count and total for one Philippine-time period.', null,
        );

        $this->assertTrue($result['covered']);
        $this->assertNull($result['message']);
    }

    public function test_a_broad_store_question_does_not_authorize_a_guessed_inventory_measure(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"our shop","clarification":"Which store area would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'How are things with our shop?', 'inventory_summary', [], 'Overall inventory quantity and value.', null,
        );

        $this->assertFalse($result['covered']);
        $this->assertFalse($result['unavailable']);
        $this->assertSame('unspecified', $result['measure']);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], 'How are things with our shop?')
            && ! str_contains($request['input'], 'stock_value'));
    }

    public function test_an_inconsistent_measure_or_invented_evidence_fails_closed(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $contradictory = $service->audit('How is our shop?', 'inventory_summary', [], 'Overall inventory.', null);
        $invented = $service->audit('How is our shop?', 'inventory_summary', [], 'Overall inventory.', null);

        $this->assertTrue($contradictory['unavailable']);
        $this->assertTrue($invented['unavailable']);
        Http::assertSentCount(3);
    }

    public function test_invalid_follow_up_measure_quote_gets_one_independent_recheck_without_store_facts(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Could you show the previous month too?', 'sales_summary', ['period' => 'last_month'],
            'Recorded sales count and total for one Philippine-time period.', null,
            trustedPreviousMeasure: true,
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(2);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertSame($requests[0]['input'], $requests[1]['input']);
        $this->assertStringContainsString('Recheck the current screened turn independently', $requests[1]['system_instruction']);
        foreach ($requests as $request) {
            $this->assertFalse($request['store']);
            $this->assertStringContainsString('"trusted_previous_measure":"sales_summary"', $request['input']);
            $this->assertStringNotContainsString('total_sales', $request['input']);
        }
    }

    public function test_recheck_keeps_a_new_broad_question_and_cashier_filter_uncovered(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"our shop","clarification":"Which store area would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"by cashier","clarification":"I cannot split this by cashier. Want the overall sales total?","offer_ungrouped":true,"language":"en"}',
            ]]]]]);
        $service = app(AssistantScopeAuditService::class);

        $broad = $service->audit('How is our shop?', 'sales_summary', ['period' => 'this_month'], 'Overall sales.', null, trustedPreviousMeasure: true);
        $filtered = $service->audit('Could you show the previous month by cashier?', 'sales_summary', ['period' => 'last_month'], 'Overall sales.', null, trustedPreviousMeasure: true);

        $this->assertFalse($broad['covered']);
        $this->assertSame('unspecified', $broad['measure']);
        $this->assertFalse($filtered['covered']);
        $this->assertSame('by cashier', $filtered['uncovered']);
        Http::assertSentCount(4);
    }

    public function test_a_second_invalid_measure_quote_stops_after_one_recheck(): void
    {
        Log::spy();
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Could you show the previous month too?', 'sales_summary', ['period' => 'last_month'],
            'Recorded sales count and total.', null, trustedPreviousMeasure: true,
        );

        $this->assertTrue($result['unavailable']);
        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic audit rejected'
                && array_keys($context) === ['stage', 'reason', 'http_status', 'latency_ms']
                && $context['stage'] === 'scope_audit'
                && $context['reason'] === 'invalid_measure_evidence_after_repair'
                && $context['http_status'] === null
                && is_int($context['latency_ms']);
        })->once();
    }

    public function test_a_pending_sales_period_is_sent_without_store_facts(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Yesterday would be great', 'sales_summary', ['period' => 'yesterday'],
            'Recorded sales count and total for one Philippine-time period.', null, 'sales_period',
        );

        $this->assertTrue($result['covered']);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], '"trusted_pending_clarification":"sales_period"')
            && ! str_contains($request['input'], 'total_sales'));
    }

    public function test_sales_clarification_refinement_requires_an_exact_current_turn_quote(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [[
                'type' => 'model_output', 'content' => [[
                    'type' => 'text', 'text' => '{"pending":"sales_period","evidence":"sales","reply":"Which period for sales totals?"}',
                ]],
            ]]])
            ->push(['status' => 'completed', 'steps' => [[
                'type' => 'model_output', 'content' => [[
                    'type' => 'text', 'text' => '{"pending":"sales_period","evidence":"totals","reply":"Which period would you like for those totals?"}',
                ]],
            ]]]);
        $service = app(AssistantScopeAuditService::class);

        $invented = $service->refineSalesClarification('Just the totals, please', 'Which store metric?', 'sales_goal', 7);
        $supported = $service->refineSalesClarification('Just the totals, please', 'Which store metric?', 'sales_goal', 7);

        $this->assertNull($invented);
        $this->assertSame(['pending' => 'sales_period', 'reply' => 'Which period would you like for those totals?'], $supported);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], '"trusted_pending_clarification":"sales_goal"')
            && ! str_contains($request['input'], 'PHP'));
    }

    public function test_a_pending_store_period_is_sent_without_the_prior_question_or_store_facts(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":false,"uncovered":"Sales","clarification":"Which sales measure would you like?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales","time_scope":"none","time_evidence":""}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Sales, please', 'sales_summary', ['period' => 'last_month'],
            'Recorded sales count and total for one Philippine-time period.', null,
            pendingStorePeriod: 'last_month',
        );

        $this->assertFalse($result['covered']);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && str_contains($request['input'], '"trusted_pending_store_period":"last_month"')
            && ! str_contains($request['input'], 'How did we do last month?')
            && ! str_contains($request['input'], 'total_sales')
            && str_contains($request['system_instruction'], 'The pending period supplies no measure'));
    }

    public function test_a_clear_sales_total_can_use_the_validated_pending_store_period(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}',
            ]]]],
        ])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Sales totals, please', 'sales_summary', ['period' => 'last_month'],
            'Recorded sales count and total for one Philippine-time period.', null,
            pendingStorePeriod: 'last_month',
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(1);
    }

    public function test_a_model_time_label_may_refer_to_the_validated_pending_period_only_when_the_tool_matches(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"last_month","time_evidence":"last month"}',
            ]]]],
        ])]);

        $matching = app(AssistantScopeAuditService::class)->audit(
            'Sales totals, then', 'sales_summary', ['period' => 'last_month'], 'Sales by period.', null,
            pendingStorePeriod: 'last_month',
        );
        $mismatched = app(AssistantScopeAuditService::class)->audit(
            'Sales totals, then', 'sales_summary', ['period' => 'this_month'], 'Sales by period.', null,
            pendingStorePeriod: 'last_month',
        );

        $this->assertTrue($matching['covered']);
        $this->assertFalse($mismatched['covered']);
        $this->assertTrue($mismatched['unavailable']);
        Http::assertSentCount(2);
    }

    public function test_a_pending_period_cannot_be_dropped_for_a_current_only_tool_or_changed_silently(): void
    {
        $coveredWithoutTime = '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"inventory","time_scope":"none","time_evidence":""}';
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $coveredWithoutTime]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => str_replace('inventory', 'sales', $coveredWithoutTime)]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"inventory","time_scope":"current","time_evidence":"current"}']]]]]);
        $service = app(AssistantScopeAuditService::class);

        $inventory = $service->audit('Inventory, please', 'inventory_summary', [], 'Current inventory only.', null, pendingStorePeriod: 'last_month');
        $wrongSalesPeriod = $service->audit('Sales, please', 'sales_summary', ['period' => 'this_month'], 'Sales by period.', null, pendingStorePeriod: 'last_month');
        $explicitCurrent = $service->audit('Current inventory, please', 'inventory_summary', [], 'Current inventory only.', null, pendingStorePeriod: 'last_month');

        $this->assertFalse($inventory['covered']);
        $this->assertFalse($inventory['unavailable']);
        $this->assertStringContainsString('last month', $inventory['message']);
        $this->assertFalse($wrongSalesPeriod['covered']);
        $this->assertStringContainsString('last month', $wrongSalesPeriod['message']);
        $this->assertTrue($explicitCurrent['covered']);
        Http::assertSentCount(3);
    }

    public function test_an_invented_qualifier_or_provider_failure_fails_closed(): void
    {
        Log::spy();
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"covered":false,"uncovered":"customer Ana","clarification":"Ask without a customer name.","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}',
            ]]]]])
            ->push(['error' => ['message' => 'Synthetic failure']], 503)
            ->push(['error' => ['message' => 'Synthetic failure']], 503);
        $service = app(AssistantScopeAuditService::class);

        $invalid = $service->audit('Show sales this month', 'sales_summary', ['period' => 'this_month'], 'Sales total.', null);
        $failed = $service->audit('Show sales this month', 'sales_summary', ['period' => 'this_month'], 'Sales total.', null);

        $this->assertTrue($invalid['unavailable']);
        $this->assertTrue($failed['unavailable']);
        $this->assertFalse($failed['covered']);
        Http::assertSentCount(3);
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic provider failed'
                && array_keys($context) === ['stage', 'http_status', 'exception', 'latency_ms']
                && $context['stage'] === 'scope_audit'
                && $context['http_status'] === 503
                && $context['exception'] === RequestException::class
                && is_int($context['latency_ms']);
        })->once();
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic audit rejected'
                && array_keys($context) === ['stage', 'reason', 'http_status', 'latency_ms']
                && $context['stage'] === 'scope_audit'
                && $context['reason'] === 'invalid_clarification'
                && $context['http_status'] === null
                && is_int($context['latency_ms']);
        })->once();
    }

    public function test_fast_audit_failure_recovers_before_any_store_fact_is_read(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Synthetic outage']], 503)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}',
            ]]]]])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Show sales this month', 'sales_summary', ['period' => 'this_month'], 'Recorded sales count and total.', null,
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(2);
    }
}
