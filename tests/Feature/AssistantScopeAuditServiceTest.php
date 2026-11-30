<?php

namespace Tests\Feature;

use App\Services\AssistantScopeAuditService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AssistantScopeAuditServiceTest extends TestCase
{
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
                'text' => '{"covered":false,"uncovered":"jacket category","clarification":"I cannot filter low stock by jacket yet. Want the overall list?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"running low"}',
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

    public function test_a_complete_periodic_tool_call_passes_the_scope_audit(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales"}',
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
                'text' => '{"measure":"unspecified","measure_evidence":"","covered":false,"uncovered":"our shop","clarification":"Which store area would you like to check?","offer_ungrouped":false,"language":"en"}',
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
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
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
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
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
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","covered":false,"uncovered":"our shop","clarification":"Which store area would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","covered":false,"uncovered":"by cashier","clarification":"I cannot split this by cashier. Want the overall sales total?","offer_ungrouped":true,"language":"en"}',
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
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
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
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":""}',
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
                'type' => 'text', 'text' => '{"covered":false,"uncovered":"Sales","clarification":"Which sales measure would you like?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales"}',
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
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals"}',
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

    public function test_an_invented_qualifier_or_provider_failure_fails_closed(): void
    {
        Log::spy();
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text',
                'text' => '{"covered":false,"uncovered":"customer Ana","clarification":"Ask without a customer name.","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales"}',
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
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales"}',
            ]]]]])]);

        $result = app(AssistantScopeAuditService::class)->audit(
            'Show sales this month', 'sales_summary', ['period' => 'this_month'], 'Recorded sales count and total.', null,
        );

        $this->assertTrue($result['covered']);
        Http::assertSentCount(2);
    }
}
