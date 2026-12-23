<?php

namespace Tests\Feature;

use App\Models\AssistantDailySnapshot;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantAgenticTurnService;
use App\Services\Assistant\AssistantDailySnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AssistantAgenticTurnServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'fictional-key',
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
            'assistant.send_store_results_to_gemini' => false,
            'assistant.agentic_scope_audit' => false,
        ]);
        $this->actingAs(User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test', 'password' => 'synthetic-password',
            'phone' => '0000000000', 'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]));
        Http::preventStrayRequests();
    }

    public function test_evidence_seeking_low_sales_question_routes_to_local_store_signals_without_leaking_results(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'signals', 'name' => 'store_signals', 'arguments' => [
                'metric_evidence' => 'low sales',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"low sales","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('For you, what might be behind our low sales?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('store_signals', $result['sources'][0]['type']);
        $this->assertStringContainsString('isn\'t a proven cause', $result['message']);
        $this->assertStringNotContainsString('example.test', $result['message']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'use store_signals')
            && ! str_contains(json_encode($request->data()), 'isn\'t a proven cause'));
    }

    public function test_explicit_sales_assessment_pdf_selects_only_the_fixed_store_signals_section(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'signals_pdf', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['store_signals'], 'metric_evidence' => 'sales assessment',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales assessment","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Please make a PDF of our sales assessment.', routingOnly: true);

        $this->assertSame(['tool' => 'assistant_report', 'args' => ['format' => 'pdf', 'sections' => ['store_signals']]], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_calendar_day_sales_call_requires_a_matching_current_turn_date_quote(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'sales_day', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'specific_date', 'date' => '2026-11-25', 'metric_evidence' => 'Sales', 'period_evidence' => 'November 25',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'wrong_day', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'specific_date', 'date' => '2026-11-24', 'metric_evidence' => 'Sales', 'period_evidence' => 'November 25',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which calendar day would you like me to check?"}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $valid = $service->answer('What about November 25 Sales I mean?', routingOnly: true);
        $mismatch = $service->answer('What about November 25 Sales I mean?', routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'specific_date', 'date' => '2026-11-25']], $valid['evaluation']);
        $this->assertSame('clarification', $mismatch['status']);
        $this->assertSame('sales_period', $mismatch['visit_context']['pending']);
    }

    public function test_direct_calendar_day_sales_pdf_keeps_the_exact_day_and_requires_pdf_evidence(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'day_pdf', 'name' => 'sales_report_pdf', 'arguments' => [
                'period' => 'specific_date', 'date' => '2026-12-01', 'metric_evidence' => 'sales',
                'period_evidence' => 'December 1', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales","time_scope":"specific_date","time_evidence":"December 1","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Please make a PDF of sales on December 1.', routingOnly: true);

        $this->assertSame(['tool' => 'sales_report_pdf', 'args' => ['period' => 'specific_date', 'date' => '2026-12-01']], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_calendar_day_sales_pdf_follow_up_inherits_only_the_verified_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'day_pdf', 'name' => 'sales_report_pdf', 'arguments' => [
                'period' => 'specific_date', 'date' => '2026-12-01', 'metric_evidence' => '',
                'period_evidence' => '', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"specific_date","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you put that in a PDF?',
            visitContext: ['intent' => 'sales_summary', 'period' => 'specific_date', 'date' => '2026-12-01'],
            routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_report_pdf', 'args' => ['period' => 'specific_date', 'date' => '2026-12-01']], $result['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"previous_sales_date":"2026-12-01"', $requests[0]['input'][0]['content'][0]['text']);
        $this->assertStringContainsString('"trusted_previous_date":"2026-12-01"', $requests[1]['input']);
        Http::assertSentCount(2);
    }

    public function test_calendar_day_pdf_follow_up_does_not_inherit_a_day_from_an_unverified_context(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which report would you like?","pending":"store_goal","turn_language":"en"}',
        ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you put that in a PDF?',
            visitContext: ['intent' => 'sales_summary', 'period' => 'specific_date', 'date' => '2026-12-08'],
            routingOnly: true,
        );

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('"previous_sales_date":null', Http::recorded()[0][0]['input'][0]['content'][0]['text']);
        Http::assertSentCount(1);
    }

    public function test_malformed_recovery_reply_asks_for_rephrasing_instead_of_claiming_an_outage(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'unstructured']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which day?","pending":"unexpected"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('What about November 25 Sales I mean?');

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('rephrase', $result['message']);
        $this->assertSame('scope_goal', $result['visit_context']['pending']);
    }

    public function test_chat_reply_uses_screened_history_and_no_store_facts(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Hey, I am here with you."}']]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hey there');

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame('Hey, I am here with you.', $result['message']);
        $this->assertSame('Hey there', $result['visit_context']['chat_history'][0]['turn']);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && $request['generation_config']['tool_choice'] === 'auto'
            && str_contains($request['input'][0]['content'][0]['text'], 'Hey there'));
    }

    public function test_a_chat_only_model_reply_cannot_promise_an_unverified_store_file(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"I can create a PDF with each product reason for you."}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot include individual adjustment reasons."}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer("Make a PDF of stock adjustments with each product's reason.");

        $this->assertSame('clarification', $result['status']);
        $this->assertStringNotContainsString('I can create', $result['message']);
        $this->assertSame('scope_goal', $result['visit_context']['pending']);
        $this->assertArrayNotHasKey('download', $result);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'Independently reconsider the screened current turn'));
    }

    public function test_an_unavailable_file_format_cannot_be_promised_as_general_chat(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Sure, I will prepare that document."}',
            ]]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('Could you prepare a DOCX for the store?');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('download', $result);
        $this->assertStringNotContainsString('prepare that document', $result['message']);
        Http::assertSentCount(1);
    }

    public function test_recorded_store_activity_today_is_a_defined_measure_without_an_activity_category(): void
    {
        Http::fakeSequence()->push(['status' => 'completed', 'steps' => [[
            'type' => 'function_call', 'id' => 'activity_today', 'name' => 'recent_activity',
            'arguments' => ['period' => 'today', 'metric_evidence' => 'going on in the store'],
        ]]]);

        $result = app(AssistantAgenticTurnService::class)->answer("What's going on in the store today?", routingOnly: true);

        $this->assertSame(['tool' => 'recent_activity', 'args' => ['period' => 'today']], $result['evaluation']);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'recorded activity; call recent_activity')
            && str_contains($request['input'][0]['content'][0]['text'], "What's going on in the store today?"));
    }

    public function test_store_questions_still_work_when_public_chat_history_is_full(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Happy to chat!"}']]]]]);
        $history = array_fill(0, 40, ['turn' => 'Hey there', 'reply' => 'Good to see you']);
        $service = app(AssistantAgenticTurnService::class);

        $store = $service->answer('Show me overall inventory', visitContext: ['chat_history' => $history], routingOnly: true);
        $chat = $service->answer('Hello again', visitContext: ['chat_history' => $history]);

        $this->assertSame(['tool' => 'inventory_summary', 'args' => []], $store['evaluation']);
        $this->assertSame('general_chat', $chat['status']);
        $this->assertStringContainsString('start a New Chat', $chat['message']);
        $this->assertSame($history, $chat['visit_context']['chat_history']);
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $input = json_decode($request['input'][0]['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([], $input['screened_public_chat_history']);
        }
    }

    public function test_provider_failure_logs_only_stage_status_type_and_latency(): void
    {
        Log::spy();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic sensitive provider message']], 503)]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hello there');

        $this->assertSame('unavailable', $result['status']);
        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic provider failed'
                && array_keys($context) === ['stage', 'http_status', 'exception', 'latency_ms']
                && $context['stage'] === 'tool_routing'
                && $context['http_status'] === 503
                && $context['exception'] === RequestException::class
                && is_int($context['latency_ms']);
        });
    }

    public function test_fast_routing_failure_recovers_into_a_model_written_chat_reply(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Synthetic outage']], 503)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Good to hear from you."}']]]]])]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hello there');

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame('Good to hear from you.', $result['message']);
        Http::assertSentCount(2);
    }

    public function test_chat_reply_accepts_a_single_json_code_fence_from_gemini(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => "```json\n{\"kind\":\"chat\",\"reply\":\"Hi there!\"}\n```"]]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hey Maanyag');

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame('Hi there!', $result['message']);
    }

    public function test_clarification_retains_an_explicit_period_for_a_natural_follow_up(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store area would you like to check?","pending":"store_goal","period":"last_month"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'Sales', 'period_evidence' => '']]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('How did we do last month?', routingOnly: true);
        $second = $service->answer('Sales, please', visitContext: $first['visit_context'], routingOnly: true);

        $this->assertSame('clarification', $first['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $first['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $second['evaluation']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['input'][0]['content'][0]['text'], '"pending_clarification_period":"last_month"'));
    }

    public function test_broad_store_clarification_keeps_the_screened_period_when_gemini_omits_it(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store measure would you like?","pending":"store_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'Sales', 'period_evidence' => '']]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('How did we do last month?', routingOnly: true);
        $second = $service->answer('Sales, please', visitContext: $first['visit_context'], routingOnly: true);

        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $first['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $second['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_repeated_measure_clarifications_keep_the_validated_period_until_a_clear_tool_request(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store measure?","pending":"store_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which totals do you mean?","pending":"store_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'Sales totals', 'period_evidence' => '']]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('How did we do last month?', routingOnly: true);
        $second = $service->answer('Just the totals please', visitContext: $first['visit_context'], routingOnly: true);
        $third = $service->answer('Sales totals, please', visitContext: $second['visit_context'], routingOnly: true);

        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $first['visit_context']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $second['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $third['evaluation']);
        Http::assertSentCount(3);
    }

    public function test_a_direct_sales_period_clarification_is_audited_against_the_known_period(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"Sales","clarification":"Which sales measure would you like for last month?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month']);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which sales measure would you like for last month?', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertFalse(isset($requests[1]['tools']));
        $this->assertSame('application/json', $requests[1]['response_format']['mime_type']);
        $this->assertStringContainsString('"trusted_pending_store_period":"last_month"', $requests[1]['input']);
        $this->assertTrue($requests[1]['store'] === false);
    }

    public function test_a_guessed_sales_period_for_broad_business_becomes_a_measure_question(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which sales period would you like?","pending":"sales_period"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which store area would you like to check?"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer("How's business been lately?", routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which store area would you like to check?', $result['message']);
        $this->assertSame(['pending' => 'store_goal'], $result['visit_context']);
        $this->assertArrayNotHasKey('evaluation', $result);
        Http::assertSentCount(2);
    }

    public function test_a_generic_pending_label_cannot_keep_a_period_question_for_broad_business(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Maayo ra pud! Which period would you like?","pending":"store_goal"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Would you like to check sales or inventory?"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer("How's business been lately?", routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Would you like to check sales or inventory?', $result['message']);
        $this->assertSame(['pending' => 'store_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_guessed_sales_period_does_not_drop_a_broad_questions_validated_period(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which sales period would you like?","pending":"sales_period"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which store area would you like for last month?"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did the shop do last month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_direct_sales_period_question_is_kept_when_the_measure_is_explicit(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period for sales?","pending":"sales_period"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"pending":"sales_period","evidence":"total sales","reply":"Which reporting period would you like for those sales totals?"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show me total sales', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which reporting period would you like for those sales totals?', $result['message']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_clear_sales_total_is_answerable_after_the_model_repeats_the_period_question(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_an_audited_known_period_sales_answer_keeps_verified_facts_local(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals, please', CarbonImmutable::parse('2026-11-22', 'Asia/Manila'), ['pending' => 'store_goal', 'period' => 'last_month']);

        $this->assertSame('answered', $result['status']);
        $this->assertStringContainsString('In October 2026, you recorded **0 sales** worth **₱0.00**.', $result['message']);
        $this->assertSame(now('Asia/Manila')->toDateString(), $result['sources'][0]['as_of'] ?? null);
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && ! str_contains($request['input'], 'PHP 0.00'));
    }

    public function test_audited_known_period_sales_does_not_drop_an_unsupported_grouping(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"I cannot split those sales by cashier. Please ask for an overall total instead.","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals by cashier, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month']);

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('cannot split', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_audited_known_period_sales_keeps_a_validated_overall_offer(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which period?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"I cannot split sales by cashier. Want the overall total for last month?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals by cashier, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month']);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'last_month']]], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_rejected_sales_period_call_keeps_the_known_period_for_a_measure_clarification(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'Sales', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"Sales","clarification":"Did you mean sales totals or another sales measure for last month?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month']);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Did you mean sales totals or another sales measure for last month?', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_scope_audit_receives_the_validated_period_from_a_broad_store_clarification(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store measure would you like?","pending":"store_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which store measure would you like for last month?"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'Sales', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('How did we do last month?', routingOnly: true);
        $second = $service->answer('Sales, please', visitContext: $first['visit_context'], routingOnly: true);

        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $first['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $second['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_pending_store_period":"last_month"', $requests[3]['input']);
        Http::assertSentCount(4);
    }

    public function test_broad_store_clarification_does_not_trust_an_invented_model_period(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store measure would you like?","pending":"store_goal","period":"last_month"}']]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did we do?', routingOnly: true);

        $this->assertSame(['pending' => 'store_goal'], $result['visit_context']);
    }

    public function test_pending_sales_period_supplies_only_the_sales_measure_for_a_period_reply(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'yesterday', 'metric_evidence' => '', 'period_evidence' => 'Yesterday']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Yesterday would be great', visitContext: ['pending' => 'sales_period'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'yesterday']], $result['evaluation']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'])
            && str_contains($request['input'], '"trusted_pending_clarification":"sales_period"'));
    }

    public function test_sales_clarification_keeps_its_validated_goal_and_period_across_three_turns(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"What would you like to know about the store?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"pending":"sales_goal","evidence":"Sales","reply":"Would you like overall sales totals or another sales result?"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store metric do you mean?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"pending":"sales_period","evidence":"totals","reply":"What reporting period would you like for those sales totals?"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Please restate the store question.","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('Sales?', routingOnly: true);
        $second = $service->answer('Just the totals, please', visitContext: $first['visit_context'], routingOnly: true);
        $third = $service->answer('Yesterday would be great', visitContext: $second['visit_context'], routingOnly: true);

        $this->assertSame(['pending' => 'sales_goal'], $first['visit_context']);
        $this->assertSame(['pending' => 'sales_period'], $second['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'yesterday']], $third['evaluation']);
        Http::assertSentCount(6);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"trusted_pending_clarification":"sales_period"')
            && ! str_contains($request['input'], 'PHP'));
    }

    public function test_rejected_guessed_sales_period_becomes_a_sales_question_without_reading_facts(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'this_week', 'metric_evidence' => 'Sales', 'period_evidence' => 'Sales?',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which reporting period would you like for sales?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which reporting period would you like for sales?', $result['message']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"missing":"period"')
            && ! str_contains($request['input'], 'PHP'));
    }

    public function test_a_sales_tool_cannot_replace_the_explicit_period_with_another_period(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'last month',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"I heard last month. Which sales result would you like?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show me sales for last month', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_generic_total_quote_keeps_a_trusted_sales_period_when_the_period_is_missing(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'yesterday', 'metric_evidence' => 'totals', 'period_evidence' => '',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which period would you like for those sales totals?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the totals, please', visitContext: ['pending' => 'sales_period'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which period would you like for those sales totals?', $result['message']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_guessed_period_does_not_erase_the_trusted_sales_measure_when_evidence_is_rejected(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'yesterday', 'metric_evidence' => 'totals', 'period_evidence' => 'totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"What period should I use for the sales totals?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the totals, please', visitContext: ['pending' => 'sales_period'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_sales_clarification_does_not_inherit_an_unsupported_filter(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot split sales by cashier.","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"pending":"none","evidence":"","reply":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier', visitContext: ['pending' => 'sales_period'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_new_reporting_period_reuses_only_an_answered_sales_summary(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $call = ['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
            'period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => 'previous month',
        ]]]];
        Http::fakeSequence()
            ->push($call)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]])
            ->push($call)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which store measure do you want for that period?"}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $sales = $service->answer('Could you show the previous month too?', visitContext: ['intent' => 'sales_summary', 'store_topic' => 'sales'], routingOnly: true);
        $ranking = $service->answer('Could you show the previous month too?', visitContext: ['intent' => 'best_sellers', 'store_topic' => 'sales'], routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $sales['evaluation']);
        $this->assertSame('clarification', $ranking['status']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_previous_measure":"sales_summary"', $requests[1]['input']);
        $this->assertStringContainsString('"missing":"measure"', $requests[3]['input']);
    }

    public function test_invalid_clarification_period_is_not_kept_as_visit_context(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store area?","pending":"store_goal","period":"some_day"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which part of the shop would you like to check?","pending":"store_goal"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did the shop do?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_tool_call_cannot_invent_a_store_measure_missing_from_the_turn(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'sales', 'period_evidence' => 'last month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which store measure would you like to check?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did our shop do last month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_generic_shop_quote_cannot_justify_a_sales_tool(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'our shop do last month', 'period_evidence' => 'last month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which store measure did you mean?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did our shop do last month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which store measure did you mean?', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'current Owner turn is in English'));
        Http::assertSent(fn (Request $request): bool => ($request['response_format']['mime_type'] ?? null) === 'application/json'
            && ! isset($request['tools']) && $request['store'] === false
            && ! str_contains($request['input'], 'rejected_tool')
            && str_contains($request['input'], '"known_period":"last_month"'));
    }

    public function test_quantity_only_evidence_does_not_turn_a_broad_follow_up_into_sales(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'Just the totals please', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which store measure do you mean by totals?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the totals please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which store measure do you mean by totals?', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_quantity_only_evidence_can_select_sales_totals_after_a_sales_goal_clarification(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'Just the totals please', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which reporting period would you like?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the totals please', visitContext: ['pending' => 'sales_goal'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which reporting period would you like?', $result['message']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_short_generic_quote_does_not_hide_an_explicit_sales_measure_in_the_turn(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'totals', 'period_evidence' => '']]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $result['evaluation']);
        Http::assertSentCount(1);
    }

    public function test_scope_audit_can_verify_an_explicit_sales_turn_when_the_model_omits_its_metric_quote(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Sales totals","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales totals, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $result['evaluation']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"trusted_pending_store_period":"last_month"'));
    }

    public function test_current_inventory_cannot_answer_a_pending_last_month_store_question(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'Inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"Inventory","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Inventory, please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('last month', $result['message']);
        $this->assertSame('store_goal', $result['visit_context']['pending']);
        $this->assertSame('last_month', $result['visit_context']['period']);
        Http::assertSentCount(2);
    }

    public function test_scope_audit_cannot_rescue_a_quantity_only_turn_without_a_store_measure(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"pending":"store_goal","evidence":"","reply":"Which store area would you like to check for last month?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the totals please', visitContext: ['pending' => 'store_goal', 'period' => 'last_month'], routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['response_format']['mime_type'] ?? null) === 'application/json'
            && str_contains($request['input'], '"validated_period":"last_month"'));
    }

    public function test_a_generic_cebuano_shop_quote_asks_for_a_measure_in_the_current_language(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'atong tindahan niaging bulan', 'period_evidence' => 'niaging bulan']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Unsa nga bahin ang gusto nimong susihon?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Kumusta atong tindahan niaging bulan?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        $this->assertSame('Unsa nga bahin ang gusto nimong susihon?', $result['message']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'current Owner turn is in Cebuano'));
    }

    public function test_invalid_structured_clarification_falls_back_without_claiming_a_store_fact(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'sales', 'period_evidence' => 'last month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"There were 99 sales."}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How did our shop do last month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertStringNotContainsString('99', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_language_hints_respect_english_requests_without_forcing_english_on_taglish(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Which sales period would you like?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Anong sales period ang gusto mo?","pending":"sales_period"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Sure, we can speak English."}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $this->assertSame('Which sales period would you like?', $service->answer('Show me total sales')['message']);
        $this->assertSame('Anong sales period ang gusto mo?', $service->answer('Show me po ang total sales')['message']);
        $this->assertSame('Sure, we can speak English.', $service->answer('English sa ta ron')['message']);

        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('current Owner turn is in English', $requests[0]['system_instruction']);
        $this->assertStringNotContainsString('Reply in English only', $requests[1]['system_instruction']);
        $this->assertStringContainsString('Owner explicitly requested English', $requests[2]['system_instruction']);
    }

    public function test_a_chat_language_preference_continues_until_the_owner_names_another_language(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Sure, we can speak English."}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Sounds good."}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Sige, Bisaya na ta."}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $english = $service->answer('English sa ta ron');
        $continued = $service->answer('Okay', visitContext: $english['visit_context']);
        $cebuano = $service->answer('Bisaya ta ron', visitContext: $continued['visit_context']);

        $this->assertSame('en', $english['visit_context']['preferred_language']);
        $this->assertSame('en', $continued['visit_context']['preferred_language']);
        $this->assertSame('ceb', $cebuano['visit_context']['preferred_language']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('previously chose English', $requests[1]['system_instruction']);
        $this->assertStringContainsString('explicitly requested Cebuano', $requests[2]['system_instruction']);
    }

    public function test_model_language_labels_keep_neutral_replies_in_the_last_store_or_chat_language(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'yesterday', 'metric_evidence' => 'sales', 'period_evidence' => 'yesterday',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Glad that helped.","turn_language":"unclear"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Maayo ra, salamat!","turn_language":"ceb"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Sige, naa ra ko dinhi.","turn_language":"unclear"}',
            ]]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $sales = $service->answer('How much money came in from sales yesterday?');
        $english = $service->answer('Alright, thanks', visitContext: $sales['visit_context']);
        $cebuano = $service->answer('Kumusta ka karon?', visitContext: $english['visit_context']);
        $continued = $service->answer('Got it', visitContext: $cebuano['visit_context']);

        $this->assertSame('en', $sales['visit_context']['recent_language']);
        $this->assertSame('en', $english['visit_context']['recent_language']);
        $this->assertSame('ceb', $cebuano['visit_context']['recent_language']);
        $this->assertSame('ceb', $continued['visit_context']['recent_language']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('latest validated exchange used English', $requests[2]['system_instruction']);
        $this->assertStringContainsString('latest validated exchange used Cebuano', $requests[4]['system_instruction']);
        $this->assertStringContainsString('"recent_reply_language":"en"', $requests[2]['input'][0]['content'][0]['text']);
        Http::assertSentCount(5);
    }

    public function test_a_multi_line_chat_reply_in_the_right_language_is_kept_without_another_call(): void
    {
        $reply = "- Post a quick try-on video.\n- Show your newest arrivals.";
        Http::fakeSequence()->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => json_encode(['kind' => 'chat', 'reply' => $reply, 'turn_language' => 'en', 'pending' => 'none']),
        ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('what should I post today?', visitContext: ['recent_language' => 'en']);

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame($reply, $result['message']);
        Http::assertSentCount(1);
    }

    public function test_a_taglish_label_is_accepted_and_the_turn_asks_for_a_taglish_reply(): void
    {
        Http::fakeSequence()->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => '{"kind":"chat","reply":"Magpahinga ka muna kahit sandali.","turn_language":"taglish"}',
        ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('pagod na ko, ano dapat kong i-post sa facebook?');

        $this->assertSame('Magpahinga ka muna kahit sandali.', $result['message']);
        $this->assertSame('mixed', $result['visit_context']['recent_language']);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'Reply in natural, everyday Taglish')
            && str_contains($request['system_instruction'], 'say plainly that you are an AI assistant'));
        Http::assertSentCount(1);
    }

    public function test_a_second_attempt_still_knows_what_the_chat_was_about(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'not json']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Bring change and extra hangers.","pending":"none"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('what should i bring?', visitContext: [
            'chat_history' => [['turn' => 'We have a bazaar this weekend.', 'reply' => 'Good luck!']],
        ]);

        $this->assertSame('Bring change and extra hangers.', $result['message']);
        $this->assertStringContainsString('We have a bazaar this weekend.', Http::recorded()[1][0]['input']);
    }

    public function test_invalid_model_language_label_is_not_kept_in_visit_context(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Hello there.","turn_language":"unsupported"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Hello there.","pending":"none"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hello there');

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame('en', $result['visit_context']['recent_language']);
        Http::assertSentCount(2);
    }

    public function test_a_clarifying_question_is_kept_when_its_review_is_not_available(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which part of the store would you like to check?","pending":"store_goal","turn_language":"en"}',
            ]]]]])
            ->whenEmpty(Http::response([], 400));

        $answer = app(AssistantAgenticTurnService::class)->answer('Can you look at the store for me?');

        $this->assertSame('clarification', $answer['status']);
        $this->assertSame('Which part of the store would you like to check?', $answer['message']);
        $this->assertSame('store_goal', $answer['visit_context']['pending']);
    }

    public function test_a_tagalog_reply_to_a_cebuano_turn_is_rewritten_in_cebuano(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Oo naman! Maaga kang dumating at magdala ng sukli.","turn_language":"ceb"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"turn_language":"ceb","reply":"Oo, pwede kaayo! Sayo og abot ug pagdala og sinsilyo."}',
            ]]]]]);

        $answer = app(AssistantAgenticTurnService::class)->answer('pwede ba ko mangayo og tips para sa bazaar ugma?');

        $this->assertSame('Oo, pwede kaayo! Sayo og abot ug pagdala og sinsilyo.', $answer['message']);
        $this->assertStringContainsString('"expected_language":"ceb"', Http::recorded()[1][0]['input']);
    }

    public function test_language_repair_uses_the_current_sentence_then_the_latest_store_language_for_a_short_reply(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Naa ra ko dinhi kung unsa imong gusto sa tindahan.","turn_language":"unclear"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"turn_language":"en","reply":"Sounds good, bro. I am here."}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"chat","reply":"Naa ra ko dinhi kung unsa imong gusto sa tindahan.","turn_language":"unclear"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"turn_language":"unclear","reply":"I am here if you need me."}',
            ]]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $english = $service->answer("Okay bro, that's cool", visitContext: ['recent_language' => 'ceb']);
        $continued = $service->answer('Okay', visitContext: ['recent_language' => 'en', 'chat_history' => $english['visit_context']['chat_history']]);

        $this->assertSame('Sounds good, bro. I am here.', $english['message']);
        $this->assertSame('en', $english['visit_context']['recent_language']);
        $this->assertSame('I am here if you need me.', $continued['message']);
        $this->assertSame('en', $continued['visit_context']['recent_language']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('draft may be in the wrong language', $requests[1]['system_instruction']);
        $this->assertStringContainsString('"latest_validated_language":"en"', $requests[3]['input']);
        Http::assertSentCount(4);
    }

    public function test_a_sales_follow_up_cannot_assume_a_period_when_none_was_kept(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'Sales', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Which reporting period would you like?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Sales, please', visitContext: ['pending' => 'store_goal']);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'sales_period'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_an_offered_aggregate_can_be_confirmed_without_retyping_its_measure_or_period(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I can show total sales this month instead. Want that?","pending":"offered_tool","offer":{"tool":"sales_summary","arguments":{"period":"this_month"}}}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => '', 'period_evidence' => '']]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('Show sales by cashier this month?', routingOnly: true);
        $second = $service->answer('Yes, please', visitContext: $first['visit_context'], routingOnly: true);

        $this->assertSame('clarification', $first['status']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']]], $first['visit_context']);
        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'this_month']], $second['evaluation']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['input'][0]['content'][0]['text'], '"pending_offer":{"tool":"sales_summary"'));
    }

    public function test_a_conversational_opener_does_not_turn_an_overall_sales_request_into_a_grouping(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('By the way, how have sales been this month?', routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'this_month']], $result['evaluation']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], 'By the way, how have sales been this month?')
            && str_contains($request['input'], '"selected_tool":"sales_summary"'));
    }

    public function test_a_grouped_sales_request_cannot_silently_run_the_ungrouped_tool(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"I cannot split sales by cashier, but I can show the total this month. Want that?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('offered_tool', $result['visit_context']['pending']);
        $this->assertSame(['period' => 'this_month'], $result['visit_context']['offer']['arguments']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"selected_tool":"sales_summary"')
            && str_contains($request['input'], 'Show sales by cashier this month?'));
    }

    public function test_an_unparseable_direct_reply_recovers_with_a_screened_scope_clarification(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'I cannot split that request.']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot break sales down by cashier. Could you ask for the overall total instead?","pending":"scope_goal"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('I cannot break sales down by cashier. Could you ask for the overall total instead?', $result['message']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"current_screened_turn":"Show sales by cashier this month?"')
            && str_contains($request['input'], '"approved_read_only_tools"')
            && ! str_contains($request['input'], 'screened_public_chat_history')
            && ! isset($request['tools'])
            && $request['store'] === false);
    }

    public function test_an_unparseable_social_reply_recovers_as_chat_without_a_store_clarification(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Hello there!']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Hey, I am here with you.","pending":"none"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Hey there');

        $this->assertSame('general_chat', $result['status']);
        $this->assertSame('Hey, I am here with you.', $result['message']);
        $this->assertSame('Hey there', $result['visit_context']['chat_history'][0]['turn']);
        Http::assertSentCount(2);
    }

    public function test_an_invalid_recovery_reply_clarifies_without_store_facts(): void
    {
        Log::spy();
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Unstructured response']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":123,"pending":"scope_goal"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('rephrase', $result['message']);
        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->atLeast()->once()->withArgs(function (string $message, array $context): bool {
            return $message === 'Assistant agentic reply rejected'
                && $context === ['stage' => 'direct_reply_recovery', 'reason' => 'invalid_reply'];
        });
    }

    public function test_a_grouped_sales_offer_keeps_the_requested_period(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"I cannot split sales by cashier. Want the overall total this month?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']], $result['visit_context']['offer']);
        $this->assertStringNotContainsString('last month', $result['message']);
    }

    public function test_a_model_cannot_offer_an_individual_sale_as_an_implicit_follow_up(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Want the latest sale?","pending":"offered_tool","offer":{"tool":"latest_unpaid_sale","arguments":{}}}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot provide sales by cashier. What supported store summary would you like?","pending":"scope_goal"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        $this->assertStringNotContainsString('latest sale', $result['message']);
        Http::assertSentCount(2);
    }

    public function test_scope_audit_rejects_a_category_qualifier_dropped_by_a_valid_tool_call(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'running low']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"jacket category","clarification":"I cannot narrow low stock to jackets. Want the overall list?","offer_ungrouped":true,"language":"en","measure":"selected","measure_evidence":"running low","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('What is running low in the jacket category?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'low_stock', 'arguments' => []], 'reply_language' => 'en'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_an_english_scope_offer_is_corrected_when_the_auditor_replies_in_cebuano(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"Dili namo makita ang sales kada cashier karon. Gusto ba nimo tan-awon ang kinatibuk-ang sales karong bulana?","offer_ungrouped":true,"language":"ceb","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"I cannot break sales down by cashier. Would you like the overall sales total this month?"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('I cannot break sales down by cashier. Would you like the overall sales total this month?', $result['message']);
        $this->assertSame('en', $result['visit_context']['reply_language']);
        $this->assertSame('offered_tool', $result['visit_context']['pending']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"requested_language":"en"')
            && str_contains($request['input'], '"unsupported_part":"by cashier"')
            && ! str_contains($request['input'], 'Dili namo makita')
            && $request['store'] === false);
    }

    public function test_the_independent_audit_can_accept_only_a_validated_pending_public_offer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Yes, please.', visitContext: [
            'pending' => 'offered_tool',
            'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']],
        ]);

        $this->assertSame('answered', $result['status']);
        $this->assertSame('sales', $result['sources'][0]['type']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"trusted_pending_offer":{"tool":"sales_summary"')
            && ! isset($request['tools'])
            && $request['store'] === false);
    }

    public function test_a_direct_clarification_offer_is_reconciled_without_using_a_wording_list(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot split sales by cashier, but I can show the overall sales summary for this month. Want that instead?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"sales_summary","evidence":"overall sales summary for this month","period_evidence":"this month"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('Show sales by cashier this month?');
        $second = $service->answer('Yes, please.', visitContext: $first['visit_context']);

        $this->assertSame('clarification', $first['status']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']], 'reply_language' => 'en'], $first['visit_context']);
        $this->assertSame('answered', $second['status']);
        $this->assertSame('sales', $second['sources'][0]['type']);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'] ?? null)
            && str_contains($request['input'], '"assistant_clarification"')
            && str_contains($request['input'], '"approved_read_only_tools"')
            && ! str_contains($request['input'], 'total_sales')
            && $request['store'] === false);
    }

    public function test_a_vague_inventory_time_can_offer_the_current_view_without_answering_the_vague_request(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot verify how stock changed lately. Would the current inventory summary help?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"inventory_summary","evidence":"current inventory summary","period_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $clarification = $service->answer("How's our stok looking latley?");
        $answer = $service->answer('Yes, the current view please.', visitContext: $clarification['visit_context']);

        $this->assertSame('clarification', $clarification['status']);
        $this->assertSame('offered_tool', $clarification['visit_context']['pending']);
        $this->assertSame(['tool' => 'inventory_summary', 'arguments' => []], $clarification['visit_context']['offer']);
        $this->assertArrayNotHasKey('sources', $clarification);
        $this->assertSame('answered', $answer['status']);
        $this->assertSame('inventory', $answer['sources'][0]['type']);
        Http::assertSentCount(3);
    }

    public function test_a_scope_audit_can_offer_current_stock_after_rejecting_a_vague_time_view(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'stok']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"stok","time_scope":"vague_or_comparison","time_evidence":"latley","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"stok","time_scope":"vague_or_comparison","time_evidence":"latley","covered":false,"uncovered":"latley","clarification":"I cannot verify how stock changed lately. Would the current inventory summary help instead?","offer_ungrouped":true,"language":"en"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $clarification = $service->answer("How's our stok looking latley?");
        $answer = $service->answer('Yes, current stock please.', visitContext: $clarification['visit_context']);

        $this->assertSame('clarification', $clarification['status']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'inventory_summary', 'arguments' => []], 'reply_language' => 'en'], $clarification['visit_context']);
        $this->assertArrayNotHasKey('sources', $clarification);
        $this->assertSame('answered', $answer['status']);
        $this->assertSame('inventory', $answer['sources'][0]['type']);
        Http::assertSentCount(4);
    }

    public function test_failed_time_recheck_keeps_a_validated_current_inventory_offer_for_a_follow_up(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory","time_scope":"vague_or_comparison","time_evidence":"recntly","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]])
            ->push(['error' => ['message' => 'Synthetic outage']], 503)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $clarification = $service->answer("What's up with our inventory recntly?");
        $answer = $service->answer('Yes, current view please.', visitContext: $clarification['visit_context']);

        $this->assertSame('clarification', $clarification['status']);
        $this->assertSame('offered_tool', $clarification['visit_context']['pending']);
        $this->assertSame(['tool' => 'inventory_summary', 'arguments' => []], $clarification['visit_context']['offer']);
        $this->assertStringContainsString('current view', $clarification['message']);
        $this->assertSame('answered', $answer['status']);
        $this->assertSame('inventory', $answer['sources'][0]['type']);
        Http::assertSentCount(4);
    }

    public function test_a_current_view_offer_is_reconciled_when_auditor_uses_a_yes_no_question(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'low stock']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"low stock","time_scope":"none","time_evidence":"","covered":false,"uncovered":"jackets","clarification":"I cannot filter low stock by jackets. Would the overall low-stock list help instead?","offer_ungrouped":false,"language":"en"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"low_stock","evidence":"overall low-stock list","period_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $clarification = $service->answer('Which jackets are low stock?');
        $answer = $service->answer('Yes, please.', visitContext: $clarification['visit_context']);

        $this->assertSame('clarification', $clarification['status']);
        $this->assertStringContainsString('overall low-stock list', $clarification['message']);
        $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => 'low_stock', 'arguments' => []], 'reply_language' => 'en'], $clarification['visit_context']);
        $this->assertArrayNotHasKey('sources', $clarification);
        $this->assertSame('answered', $answer['status']);
        $this->assertSame('inventory', $answer['sources'][0]['type']);
        Http::assertSentCount(4);
    }

    public function test_a_cebuano_period_in_a_direct_offer_is_kept_for_a_confirmation(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Dili nako mahatag ang sales kada cashier. Gusto ba nimo ang kinatibuk-ang sales karong bulan?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"sales_summary","evidence":"kinatibuk-ang sales karong bulan","period_evidence":"karong bulan"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Pila ang sales kada cashier karong bulan?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('offered_tool', $result['visit_context']['pending']);
        $this->assertSame(['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']], $result['visit_context']['offer']);
        Http::assertSentCount(2);
    }

    public function test_a_clarification_without_an_explicit_public_offer_stays_a_scope_question(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot provide that cashier breakdown. Could you ask for a supported store summary?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"none","evidence":"","period_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_an_offered_individual_detail_cannot_be_reconciled_as_a_public_tool(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I can show the latest unpaid sale instead. Want that?","pending":"scope_goal"}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"latest_unpaid_sale","evidence":"latest unpaid sale","period_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?');

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_changed_or_filtered_follow_up_cannot_execute_the_pending_offer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"I cannot provide a cashier breakdown.","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"I cannot break that down by cashier. Would you like the overall total?","pending":"scope_goal"}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Yes, please, but by cashier.', visitContext: [
            'pending' => 'offered_tool',
            'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']],
        ]);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal'], $result['visit_context']);
        Http::assertSentCount(2);
    }

    public function test_a_private_follow_up_cannot_consume_a_pending_public_offer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fake();

        $result = app(AssistantAgenticTurnService::class)->answer('My password is secret123. Yes, please.', visitContext: [
            'pending' => 'offered_tool',
            'offer' => ['tool' => 'sales_summary', 'arguments' => ['period' => 'this_month']],
        ]);

        $this->assertNotSame('answered', $result['status']);
        Http::assertNothingSent();
    }

    public function test_a_failed_scope_language_correction_uses_a_safe_english_fallback(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"by cashier","clarification":"Dili namo makita ang sales kada cashier karon. Gusto ba nimo tan-awon ang kinatibuk-ang sales karong bulana?","offer_ungrouped":true,"language":"ceb","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"reply":"Dili namo makita ang sales kada cashier karon."}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales by cashier this month?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('I can\'t check “by cashier” with my store summaries. Could you ask the full question again for an overall view?', $result['message']);
        $this->assertSame(['pending' => 'scope_goal', 'reply_language' => 'en'], $result['visit_context']);
        Http::assertSentCount(3);
    }

    public function test_scope_audit_accepts_a_complete_sales_tool_call(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $responses = Http::sequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]]);
        $timeouts = [];
        Http::fake(['generativelanguage.googleapis.com/*' => function (Request $request, array $options) use ($responses, &$timeouts) {
            $timeouts[] = $options['timeout'];

            return $responses($request);
        }]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show sales this month', routingOnly: true);

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'this_month']], $result['evaluation']);
        $this->assertSame([10, 7], $timeouts);
        Http::assertSentCount(2);
    }

    public function test_scope_audit_rechecks_invented_measure_evidence_for_a_verified_sales_follow_up(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => [
                'period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => 'previous month',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":""}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Could you show the previous month too?', visitContext: ['intent' => 'sales_summary'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'last_month']], $result['evaluation']);
        Http::assertSentCount(3);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_previous_measure":"sales_summary"', $requests[1]['input']);
        $this->assertSame($requests[1]['input'], $requests[2]['input']);
        $this->assertFalse($requests[2]['store']);
    }

    public function test_a_guessed_tool_for_a_broad_shop_question_becomes_a_measure_clarification(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'shop']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"shop","clarification":"Which store area would you like to check?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How are things with our shop?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame('Which store area would you like to check?', $result['message']);
        $this->assertSame(['pending' => 'store_goal', 'reply_language' => 'en'], $result['visit_context']);
        $this->assertArrayNotHasKey('evaluation', $result);
        Http::assertSentCount(2);
    }

    public function test_a_broad_period_question_keeps_its_period_while_asking_for_a_measure(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'last_month', 'metric_evidence' => 'shop', 'period_evidence' => 'last month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"unspecified","measure_evidence":"","time_scope":"none","time_evidence":"","covered":false,"uncovered":"big picture","clarification":"Which store measure would you like for last month?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Give me the big picture on how the shop did last month', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'store_goal', 'period' => 'last_month', 'reply_language' => 'en'], $result['visit_context']);
        $this->assertArrayNotHasKey('evaluation', $result);
        Http::assertSentCount(2);
    }

    public function test_scope_audit_keeps_an_unsupported_scope_distinct_when_no_safe_offer_exists(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'almost sold out']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"tops","clarification":"Would you like the low stock items filtered by tops?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"almost sold out","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Which tops are almost sold out?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal', 'reply_language' => 'en'], $result['visit_context']);
        $this->assertSame('I can\'t check “tops” with my store summaries. Could you ask the full question again for an overall view?', $result['message']);
        $this->assertStringNotContainsString('filtered by tops', $result['message']);
        Http::assertSentCount(2);
    }

    public function test_varied_vague_time_wording_can_offer_a_current_view_without_an_unverified_result(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $cases = [
            [
                'turn' => "What's up with the inventory recntly?",
                'tool' => 'inventory_summary', 'metric' => 'inventory', 'uncovered' => 'recntly',
                'clarification' => 'What would you like to check in the current inventory view?', 'language' => 'en',
                'offer' => 'I cannot verify inventory changes over that time. Would the current inventory view help?',
            ],
            [
                'turn' => 'How have unpaid balances shifted these days?',
                'tool' => 'unpaid_aggregate', 'metric' => 'unpaid balances', 'uncovered' => 'these days',
                'clarification' => 'What would you like to know from the current unpaid balance instead?', 'language' => 'en',
                'offer' => 'I cannot verify changes over those days. Would the current unpaid balance help?',
            ],
            [
                'turn' => 'Unsa man ang nahitabo sa inventory bag-ohay?',
                'tool' => 'inventory_summary', 'metric' => 'inventory', 'uncovered' => 'bag-ohay',
                'clarification' => 'Unsa nga kasamtangang impormasyon sa inventory ang gusto nimong tan-awon?', 'language' => 'ceb',
                'offer' => 'Dili nako ma-verify ang kausaban sa bag-ohay nga panahon. Gusto ba nimo ang kasamtangang inventory?',
            ],
        ];
        $responses = Http::sequence();

        foreach ($cases as $case) {
            $responses->push(['status' => 'completed', 'steps' => [[
                'type' => 'function_call', 'id' => 'call_store', 'name' => $case['tool'],
                'arguments' => ['metric_evidence' => $case['metric']],
            ]]]);
            $responses->push(['status' => 'completed', 'steps' => [[
                'type' => 'model_output', 'content' => [[
                    'type' => 'text', 'text' => json_encode([
                        'covered' => false, 'uncovered' => $case['uncovered'],
                        'clarification' => $case['clarification'], 'offer_ungrouped' => false,
                        'language' => $case['language'], 'measure' => 'selected',
                        'measure_evidence' => $case['metric'], 'time_scope' => 'vague_or_comparison',
                        'time_evidence' => $case['uncovered'],
                    ], JSON_THROW_ON_ERROR),
                ]],
            ]]]);
            $responses->push(['status' => 'completed', 'steps' => [[
                'type' => 'model_output', 'content' => [[
                    'type' => 'text', 'text' => json_encode([
                        'covered' => false, 'uncovered' => $case['uncovered'],
                        'clarification' => $case['offer'], 'offer_ungrouped' => true,
                        'language' => $case['language'], 'measure' => 'selected',
                        'measure_evidence' => $case['metric'], 'time_scope' => 'vague_or_comparison',
                        'time_evidence' => $case['uncovered'],
                    ], JSON_THROW_ON_ERROR),
                ]],
            ]]]);
        }

        Http::fake(['generativelanguage.googleapis.com/*' => $responses]);

        foreach ($cases as $case) {
            $result = app(AssistantAgenticTurnService::class)->answer($case['turn'], routingOnly: true);

            $this->assertSame('clarification', $result['status']);
            $this->assertSame($case['offer'], $result['message']);
            $this->assertSame(['pending' => 'offered_tool', 'offer' => ['tool' => $case['tool'], 'arguments' => []], 'reply_language' => $case['language']], $result['visit_context']);
            $this->assertArrayNotHasKey('evaluation', $result);
        }

        Http::assertSentCount(9);
    }

    public function test_unsupported_scope_fallback_uses_cebuano_without_promising_the_filter(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'hapit mahurot']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"jacket","clarification":"Would you like me to filter by jacket?","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"hapit mahurot","time_scope":"none","time_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"tool":"none","evidence":"","period_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Unsa nga jacket ang hapit mahurot?', routingOnly: true);

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal', 'reply_language' => 'ceb'], $result['visit_context']);
        $this->assertStringContainsString('Dili nako maapil ang “jacket”', $result['message']);
        Http::assertSentCount(3);
    }

    public function test_a_catalog_product_qualifier_cannot_turn_into_an_overall_low_stock_answer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $owner = User::query()->where('role', 'store_owner')->firstOrFail();
        $category = Category::query()->create(['category_name' => 'Synthetic outerwear', 'status' => 'active']);
        Product::query()->create([
            'product_code' => 'SYN-JACKET', 'product_name' => 'Synthetic Denim Jacket',
            'category_id' => $category->id, 'description' => 'Fictional product',
            'price' => 10, 'quantity' => 2, 'low_stock_threshold' => 1,
            'image' => '', 'status' => 'active', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'low-stock']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_low', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'low-stock']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"low-stock","time_scope":"none","time_evidence":""}']]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $filtered = $service->answer('Pila ka low-stock nga jacket karon sa tindahan?', routingOnly: true);
        $overall = $service->answer('Show the overall low-stock products', routingOnly: true);

        $this->assertSame('clarification', $filtered['status']);
        $this->assertStringContainsString('Dili nako maapil ang “jacket”', $filtered['message']);
        $this->assertSame(['tool' => 'low_stock', 'args' => []], $overall['evaluation']);
        Http::assertSentCount(3);
    }

    public function test_scope_audit_ignores_an_old_offer_when_the_owner_explicitly_switches_store_topics(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":false,"uncovered":"sales","clarification":"You asked about sales instead.","offer_ungrouped":false,"language":"en","measure":"different","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'this_month', 'metric_evidence' => 'sales', 'period_evidence' => 'this month']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en","measure":"selected","measure_evidence":"sales","time_scope":"none","time_evidence":""}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Show me total sales for this month, please.',
            visitContext: ['pending' => 'offered_tool', 'offer' => ['tool' => 'low_stock', 'arguments' => []]],
            routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_summary', 'args' => ['period' => 'this_month']], $result['evaluation']);
        Http::assertSent(fn (Request $request): bool => is_string($request['input'])
            && str_contains($request['input'], '"trusted_pending_offer":null'));
    }

    public function test_a_short_ambiguous_follow_up_uses_the_validated_previous_reply_language(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Please restate the full store question.","pending":"scope_goal"}',
            ]]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Yes, please', visitContext: ['pending' => 'scope_goal', 'reply_language' => 'en'], routingOnly: true,
        );

        $this->assertSame('clarification', $result['status']);
        $this->assertSame(['pending' => 'scope_goal', 'reply_language' => 'en'], $result['visit_context']);
        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'previous clarification was in English')
            && str_contains($request['input'][0]['content'][0]['text'], '"pending_reply_language":"en"'));
    }

    public function test_private_credential_is_blocked_before_a_provider_call(): void
    {
        Http::fake();

        $result = app(AssistantAgenticTurnService::class)->answer('password: fictional-secret');

        $this->assertSame('declined', $result['status']);
        Http::assertNothingSent();
    }

    public function test_valid_store_tool_is_selected_without_releasing_facts_to_gemini(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_1', 'name' => 'unpaid_aggregate', 'arguments' => ['metric_evidence' => 'outstanding']]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('How much is outstanding overall?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('unpaid_summary', $result['sources'][0]['type']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => ! str_contains(json_encode($request->data()), 'outstanding_balance'));
    }

    public function test_incomplete_scope_clarifies_across_different_store_tools_without_reading_facts(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_unpaid', 'name' => 'unpaid_aggregate', 'arguments' => ['metric_evidence' => 'unpaid balances']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"unpaid balances","time_scope":"vague_or_comparison","time_evidence":"over the past few days","covered":false,"uncovered":"over the past few days","clarification":"I can show the current unpaid balance, but not its change over that interval. Would you like the current total?","offer_ungrouped":true,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_inventory', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'units']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"units","time_scope":"last_week","time_evidence":"last week","covered":false,"uncovered":"last week","clarification":"I can show current inventory, but not last week’s stock. Would you like the current total?","offer_ungrouped":true,"language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_best', 'name' => 'best_sellers', 'arguments' => ['metric_evidence' => 'sold best']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":false,"uncovered":"this month","clarification":"I can show the all-time ranking, but not a ranking for that month. Would you like the all-time list?","offer_ungrouped":true,"language":"en"}',
            ]]]]]);
        $service = app(AssistantAgenticTurnService::class);

        $unpaid = $service->answer('How have unpaid balances changed over the past few days?');
        $inventory = $service->answer('How many units did we have last week?');
        $bestSellers = $service->answer('Which products sold best this month?');

        foreach ([$unpaid, $inventory, $bestSellers] as $result) {
            $this->assertSame('clarification', $result['status']);
            $this->assertSame('offered_tool', $result['visit_context']['pending']);
            $this->assertArrayNotHasKey('sources', $result);
        }
        $this->assertSame('unpaid_aggregate', $unpaid['visit_context']['offer']['tool']);
        $this->assertSame('inventory_summary', $inventory['visit_context']['offer']['tool']);
        $this->assertSame('best_sellers', $bestSellers['visit_context']['offer']['tool']);
        Http::assertSentCount(6);
    }

    public function test_a_period_best_seller_question_runs_only_the_validated_period_ranking(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_best', 'name' => 'best_sellers', 'arguments' => [
                'period' => 'this_month', 'metric_evidence' => 'sold best', 'period_evidence' => 'this month',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"this_month","time_evidence":"this month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Which products sold best this month?', CarbonImmutable::parse('2026-11-15 12:00:00', 'Asia/Manila'),
        );

        $this->assertSame('answered', $result['status']);
        $this->assertSame('There are no paid sales for November 2026, so I can\'t rank your best sellers.', $result['message']);
        $this->assertSame('best_sellers', $result['sources'][0]['type']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && ! str_contains(json_encode($request->data()), 'Synthetic Customer'));
    }

    public function test_an_explicit_all_time_best_seller_question_uses_the_unperioded_ranking(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'all_best', 'name' => 'best_sellers', 'arguments' => [
                'metric_evidence' => 'sold best',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sold best","time_scope":"all_time","time_evidence":"all time","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Which products sold best all time?', routingOnly: true);

        $this->assertSame('evaluation', $result['status']);
        $this->assertSame(['tool' => 'best_sellers', 'args' => []], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_a_period_only_follow_up_can_continue_a_verified_best_seller_answer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_best', 'name' => 'best_sellers', 'arguments' => [
                'period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => 'last month',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"last_month","time_evidence":"last month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'What about last month?', visitContext: ['intent' => 'best_sellers'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'best_sellers', 'args' => ['period' => 'last_month']], $result['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"previous_store_topic":"best_sellers"', $requests[0]['input'][0]['content'][0]['text']);
        $this->assertStringContainsString('period-only follow-up to best_sellers', $requests[0]['system_instruction']);
        $this->assertStringContainsString('"trusted_previous_measure":"best_sellers"', $requests[1]['input']);
        Http::assertSentCount(2);
    }

    public function test_a_direct_sales_pdf_request_returns_only_a_local_owner_download_link(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_pdf', 'name' => 'sales_report_pdf', 'arguments' => [
                'period' => 'last_month', 'metric_evidence' => 'sales report', 'period_evidence' => 'last month', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"sales report","time_scope":"last_month","time_evidence":"last month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Make a PDF sales report for last month', CarbonImmutable::parse('2026-12-02', 'Asia/Manila'),
        );

        $this->assertSame('answered', $result['status']);
        $this->assertSame('file', $result['answer_type']);
        $this->assertStringStartsWith('/assistant/sales-report.pdf?', $result['download']);
        $this->assertSame('sales_summary', $result['visit_context']['intent']);
        $this->assertSame('last_month', $result['visit_context']['period']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && ! str_contains(json_encode($request->data()), 'sales-report-monthly-2026-11-02.pdf'));
    }

    public function test_a_whole_store_pdf_request_returns_a_local_link_without_sending_store_results_to_gemini(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_store_pdf', 'name' => 'store_overview_pdf', 'arguments' => [
                'metric_evidence' => 'whole store', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"whole store","time_scope":"current","time_evidence":"right now","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Make me a PDF overview of the whole store right now.');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('file', $result['answer_type']);
        $this->assertStringStartsWith('/assistant/store-overview.pdf?', $result['download']);
        $this->assertSame('store_overview_pdf', $result['visit_context']['intent']);
        $this->assertArrayNotHasKey('sources', $result);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && ! str_contains(json_encode($request->data()), 'outstanding_balance'));
    }

    public function test_a_natural_inventory_pdf_request_selects_local_sections_without_sending_report_data_to_gemini(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'],
                'metric_evidence' => 'Products/Inventory',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"Products/Inventory","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Uhm can you perhaps generate me a Products/Inventory pdf?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('file', $result['answer_type']);
        $this->assertStringStartsWith('/assistant/report?', $result['download']);
        $this->assertSame('assistant_report', $result['visit_context']['intent']);
        $this->assertArrayNotHasKey('sources', $result);
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('stock_value', json_encode($request->data()));
        }
    }

    public function test_a_redundant_pdf_clarification_gets_one_bounded_model_recheck_and_scope_audit(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which sections would you like in the PDF?","pending":"scope_goal","turn_language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'rechecked_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments'],
                'metric_evidence' => 'current inventory totals and stock adjustments',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"current inventory totals and stock adjustments","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Could you make a PDF with current inventory totals and stock adjustments?', routingOnly: true,
        );

        $this->assertSame(['tool' => 'assistant_report', 'args' => ['format' => 'pdf', 'sections' => ['inventory_totals', 'stock_adjustments']]], $result['evaluation']);
        Http::assertSentCount(3);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertCount(3, $requests[1]['tools']);
        $this->assertSame('any', $requests[1]['generation_config']['tool_choice']);
        foreach ($requests as $request) {
            $this->assertStringNotContainsString('stock_value', json_encode($request->data()));
        }
    }

    public function test_pdf_recheck_cannot_silently_drop_a_requested_section(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which sections would you like in the PDF?","pending":"scope_goal","turn_language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'incomplete_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory totals","time_scope":"none","time_evidence":"","covered":false,"uncovered":"stock adjustments","clarification":"Which supported report scope would you like instead?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Could you make a PDF with inventory totals and stock adjustments?');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('download', $result);
        Http::assertSentCount(3);
    }

    public function test_a_generic_inventory_file_request_cannot_be_silently_converted_to_pdf(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'],
                'metric_evidence' => 'inventory',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which file format would you like for the inventory report?","pending":"scope_goal","turn_language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Could you create an inventory file?');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('download', $result);
        Http::assertSentCount(2);
    }

    public function test_a_yesterday_inventory_pdf_request_keeps_its_historical_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'Asia/Manila'));
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-12-02 14:00:00']);
        app(AssistantDailySnapshotService::class)->captureDay('2026-12-03', 'manual');
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_historical_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'],
                'as_of' => '2026-12-03', 'metric_evidence' => 'Products/Inventory',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"Products/Inventory","time_scope":"yesterday","time_evidence":"yesterday","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer("Could you make a PDF for yesterday's Products/Inventory?");

        $this->assertSame('answered', $result['status']);
        $this->assertStringContainsString('as_of=2026-12-03', $result['download']);
        Http::assertSentCount(2);
    }

    public function test_an_explicit_natural_date_inventory_pdf_request_keeps_its_historical_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00', 'Asia/Manila'));
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-12-02 14:00:00']);
        app(AssistantDailySnapshotService::class)->captureDay('2026-12-03', 'manual');
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_historical_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products'],
                'as_of' => '2026-12-03', 'metric_evidence' => 'historical inventory',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"historical inventory","time_scope":"specific_date","time_evidence":"December 3, 2026","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Create a PDF of the historical inventory for December 3, 2026, with inventory totals and active products.');

        $this->assertSame('answered', $result['status']);
        $this->assertStringContainsString('as_of=2026-12-03', $result['download']);
        Http::assertSentCount(2);
    }

    public function test_a_pdf_follow_up_uses_only_the_verified_sales_period(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_pdf', 'name' => 'sales_report_pdf', 'arguments' => [
                'period' => 'last_month', 'metric_evidence' => '', 'period_evidence' => '', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"last_month","time_evidence":"last month","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you make that a PDF?', visitContext: ['intent' => 'sales_summary', 'period' => 'last_month'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_report_pdf', 'args' => ['period' => 'last_month']], $result['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"previous_sales_period":"last_month"', $requests[0]['input'][0]['content'][0]['text']);
        $this->assertStringContainsString('"trusted_previous_period":"last_month"', $requests[1]['input']);
        Http::assertSentCount(2);
    }

    public function test_a_generic_clarification_can_recover_a_verified_sales_pdf_follow_up(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which store area and period would you like?","pending":"store_goal","turn_language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"this_week","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you put that in a PDF for me?', visitContext: ['intent' => 'sales_summary', 'period' => 'this_week'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_report_pdf', 'args' => ['period' => 'this_week']], $result['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertStringContainsString('"trusted_previous_period":"this_week"', $requests[1]['input']);
        $this->assertStringNotContainsString('total_sales', json_encode($requests[1]->data()));
        Http::assertSentCount(2);
    }

    public function test_report_pdf_follow_ups_keep_each_verified_store_topic_to_one_section(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $cases = [
            ['inventory_summary', 'inventory_totals', 'Can you put that in a PDF?'],
            ['unpaid_summary', 'unpaid_balances', 'Pwede na nimo himoong PDF?'],
            ['current_activity', 'activity_today', 'Could you make a PDF of that?'],
            ['store_signals', 'store_signals', 'Could you put that assessment in a PDF?'],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as $case) {
            $language = $case[0] === 'unpaid_summary' ? 'ceb' : 'en';
            $sequence->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which report?","pending":"store_goal","turn_language":"'.$language.'"}',
            ]]]]])->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"'.$language.'"}',
            ]]]]]);
        }

        foreach ($cases as [$topic, $section, $turn]) {
            $result = app(AssistantAgenticTurnService::class)->answer($turn, visitContext: ['intent' => $topic], routingOnly: true);
            $this->assertSame(['tool' => 'assistant_report', 'args' => ['format' => 'pdf', 'sections' => [$section]]], $result['evaluation']);
        }
        Http::assertSentCount(8);
    }

    public function test_changed_report_scope_does_not_inherit_the_previous_inventory_answer(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which report?","pending":"store_goal","turn_language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"different","measure_evidence":"unpaid balances","time_scope":"none","time_evidence":"","covered":false,"uncovered":"unpaid balances","clarification":"Which current store measure would you like in the PDF?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Put the unpaid balances in a PDF instead', visitContext: ['intent' => 'inventory_summary'],
        );

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('download', $result);
    }

    public function test_overbroad_pdf_tool_choice_is_narrowed_to_the_last_verified_answer_after_audit(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'broad_report', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'],
                'metric_evidence' => 'that',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"none","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Could you put that in a PDF for me?', visitContext: ['intent' => 'inventory_summary'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'assistant_report', 'args' => ['format' => 'pdf', 'sections' => ['inventory_totals']]], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_a_pdf_tool_missing_model_evidence_uses_the_verified_sales_period_only_after_audit(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_pdf', 'name' => 'sales_report_pdf', 'arguments' => [
                'period' => 'this_week', 'period_evidence' => '', 'format_evidence' => 'PDF',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"","time_scope":"this_week","time_evidence":"","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you put that in a PDF for me?', visitContext: ['intent' => 'sales_summary', 'period' => 'this_week'], routingOnly: true,
        );

        $this->assertSame(['tool' => 'sales_report_pdf', 'args' => ['period' => 'this_week']], $result['evaluation']);
        Http::assertSentCount(2);
    }

    public function test_a_changed_scope_cannot_be_recovered_as_a_sales_pdf(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which report would you like?","pending":"store_goal","turn_language":"en"}',
            ]]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"different","measure_evidence":"customer breakdown","time_scope":"none","time_evidence":"","covered":false,"uncovered":"customer breakdown","clarification":"Which overall store measure would you like instead?","offer_ungrouped":false,"language":"en"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer(
            'Can you put the customer breakdown in a PDF?', visitContext: ['intent' => 'sales_summary', 'period' => 'this_week'],
        );

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('download', $result);
        Http::assertSentCount(2);
    }

    public function test_invalid_tool_arguments_receive_one_structured_error_and_no_store_result(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_2', 'name' => 'sales_summary', 'arguments' => ['period' => 'today', 'customer' => 'Fictional', 'metric_evidence' => 'sales', 'period_evidence' => '']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"clarification","reply":"Please ask for overall sales without a customer filter."}']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show overall sales for a fictional customer');

        $this->assertSame('clarification', $result['status']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['generation_config']['tool_choice'] ?? null) === 'none'
            && str_contains(json_encode($request['input']), 'unsupported_scope')
            && ! str_contains(json_encode($request['input']), 'outstanding_balance'));
    }

    public function test_a_wrong_pdf_tool_can_be_reselected_as_a_verified_inventory_fact(): void
    {
        config(['assistant.agentic_scope_audit' => true]);
        $responses = Http::sequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'wrong_file', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'correct_fact', 'name' => 'inventory_summary', 'arguments' => [
                'metric_evidence' => 'inventory totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"measure":"selected","measure_evidence":"inventory totals","time_scope":"current","time_evidence":"current","covered":true,"uncovered":"","clarification":"","offer_ungrouped":false,"language":"en"}',
            ]]]]]);
        $timeouts = [];
        Http::fake(['generativelanguage.googleapis.com/*' => function (Request $request, array $options) use ($responses, &$timeouts) {
            $timeouts[] = $options['timeout'];

            return $responses($request);
        }]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the current inventory totals, please.', routingOnly: true);

        $this->assertSame(['tool' => 'inventory_summary', 'args' => []], $result['evaluation']);
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
        $this->assertSame('auto', $requests[1]['generation_config']['tool_choice']);
        $this->assertStringContainsString('missing_format_evidence', json_encode($requests[1]['input'], JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('stock_value', json_encode($requests[1]['input'], JSON_THROW_ON_ERROR));
        $this->assertSame([10, 4, 7], $timeouts);
        Http::assertSentCount(3);
    }

    public function test_a_second_invalid_tool_choice_stops_without_a_store_read_or_another_provider_call(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'wrong_file', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'still_wrong', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the current inventory totals, please.');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('sources', $result);
        Http::assertSentCount(2);
    }

    public function test_a_failed_tool_reselection_stops_with_a_local_clarification(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'wrong_file', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]])
            ->push('Service unavailable', 503);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the current inventory totals, please.');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('sources', $result);
        Http::assertSentCount(2);
    }

    public function test_a_tool_reselection_without_one_function_call_stops_locally(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'wrong_file', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals'], 'metric_evidence' => 'inventory totals',
            ]]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
                'type' => 'text', 'text' => '{"kind":"clarification","reply":"Which inventory view would you like?","pending":"scope_goal"}',
            ]]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Just the current inventory totals, please.');

        $this->assertSame('clarification', $result['status']);
        $this->assertArrayNotHasKey('sources', $result);
        Http::assertSentCount(2);
    }

    public function test_local_only_adjustment_tool_never_returns_its_result_to_gemini(): void
    {
        config(['assistant.send_store_results_to_gemini' => true]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_3', 'name' => 'adjustment_totals', 'arguments' => ['kind' => 'damaged', 'period' => 'today', 'metric_evidence' => 'damaged-item adjustments', 'period_evidence' => 'today']]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('How many damaged-item adjustments today?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('inventory_adjustments', $result['sources'][0]['type']);
        Http::assertSentCount(1);
    }

    public function test_adjustment_call_without_a_period_returns_the_all_time_local_total(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'all_damaged', 'name' => 'adjustment_totals', 'arguments' => [
                'kind' => 'damaged', 'metric_evidence' => 'damaged item adjustments',
            ]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('How many damaged item adjustments?');

        $this->assertSame('answered', $result['status']);
        $this->assertStringContainsString('all recorded time', $result['message']);
        $this->assertSame('inventory_adjustments', $result['sources'][0]['type']);
        Http::assertSentCount(1);
    }

    public function test_adjustment_call_cannot_omit_the_requested_period(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'dropped_month', 'name' => 'adjustment_totals', 'arguments' => [
                'kind' => 'damaged', 'metric_evidence' => 'damaged item adjustments',
            ]]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('How many damaged item adjustments last month?');

        $this->assertNotSame('answered', $result['status']);
        $this->assertArrayNotHasKey('sources', $result);
    }

    public function test_individual_unpaid_sale_requires_confirmation_and_stays_local(): void
    {
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_private', 'name' => 'latest_unpaid_sale', 'arguments' => ['metric_evidence' => 'latest unpaid sale']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'call_private', 'name' => 'latest_unpaid_sale', 'arguments' => ['metric_evidence' => '']]]]);
        $service = app(AssistantAgenticTurnService::class);

        $first = $service->answer('Show me the latest unpaid sale.');
        $second = $service->answer('Yes, show it here.', visitContext: $first['visit_context']);

        $this->assertSame('clarification', $first['status']);
        $this->assertSame('latest_pending_sale_confirmation', $first['visit_context']['pending']);
        $this->assertSame('answered', $second['status']);
        $this->assertSame('No pending unpaid sale with a positive balance was found.', $second['message']);
        Http::assertSentCount(2);
    }

    public function test_stateless_fact_continuation_preserves_thought_and_falls_back_on_invented_number(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [
                ['type' => 'thought', 'signature' => 'fictional-signature'],
                ['type' => 'function_call', 'id' => 'call_sales', 'name' => 'sales_summary', 'arguments' => ['period' => 'today', 'metric_evidence' => 'sales', 'period_evidence' => 'today']],
            ]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Recorded sales: 9999 transactions.']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('What were our sales today?');

        $this->assertSame('answered', $result['status']);
        $this->assertStringNotContainsString('9999', $result['message']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['generation_config']['tool_choice'] ?? null) === 'none'
            && ($request['input'][1]['signature'] ?? null) === 'fictional-signature'
            && ($request['input'][3]['type'] ?? null) === 'function_result'
            && str_contains($request['input'][3]['result'][0]['text'] ?? '', '"knowledge_records"')
            && ! str_contains($request['input'][3]['result'][0]['text'] ?? '', '"sales":')
            && $request['store'] === false);
    }

    public function test_reviewed_store_sharing_path_phrases_only_the_retrieved_numeric_record(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'inventory_call', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'There are 0 active products and 0 units in stock.']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How is our inventory right now?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('There are 0 active products and 0 units in stock.', $result['message']);
        $this->assertSame('inventory', $result['sources'][0]['type']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['generation_config']['tool_choice'] ?? null) === 'none'
            && str_contains($request['input'][2]['result'][0]['text'] ?? '', '"source_type":"inventory_summary"')
            && ! str_contains($request['input'][2]['result'][0]['text'] ?? '', 'customer'));
    }

    public function test_phrased_store_answer_is_told_the_owners_language_and_a_tagalog_drift_falls_back_to_the_local_answer(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'inventory_call', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'May 0 active products at 0 units pa po sa stock ngayon.']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How is our inventory right now?');

        $this->assertSame('answered', $result['status']);
        $this->assertStringNotContainsString(' po ', $result['message']);
        $this->assertStringNotContainsString('ngayon', $result['message']);
        $this->assertSame('inventory', $result['sources'][0]['type']);
        Http::assertSent(fn (Request $request): bool => ($request['generation_config']['tool_choice'] ?? null) === 'none'
            && str_contains($request['system_instruction'] ?? '', 'Reply in English only'));
    }

    public function test_phrased_store_answer_keeps_a_cebuano_reply_to_a_cebuano_question(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'inventory_call', 'name' => 'inventory_summary', 'arguments' => ['metric_evidence' => 'inventory']]]])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Naa kay 0 active products ug 0 units sa stock karon.']]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Unsa ang status sa atong inventory karon?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('Naa kay 0 active products ug 0 units sa stock karon.', $result['message']);
    }

    public function test_reviewed_store_sharing_path_keeps_unsupported_context_records_local(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'low_stock_call', 'name' => 'low_stock', 'arguments' => ['metric_evidence' => 'low-stock products']]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('List our low-stock products.');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('inventory', $result['sources'][0]['type']);
        Http::assertSentCount(1);
    }

    public function test_recent_activity_stays_local_with_aggregate_evidence_when_sharing_is_enabled(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Manila'));
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed',
            'steps' => [['type' => 'function_call', 'id' => 'activity_call', 'name' => 'recent_activity', 'arguments' => ['period' => 'today', 'metric_evidence' => 'store today']]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('What is going on in the store today?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('recorded_activity', $result['sources'][0]['type']);
        $this->assertSame('2026-12-07', $result['sources'][0]['as_of']);
        $this->assertStringContainsString('Here\'s what was recorded today, December 7, 2026', $result['message']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => ! str_contains(json_encode($request->data()), 'Current activity summary')
            && ! str_contains(json_encode($request->data()), 'knowledge_records'));
    }

    public function test_store_signals_stays_local_with_fresh_aggregate_source_when_sharing_is_enabled(): void
    {
        config(['assistant.send_store_results_to_gemini' => true, 'assistant.store_sharing_reviewed' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00:00', 'Asia/Manila'));
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed',
            'steps' => [['type' => 'function_call', 'id' => 'signals_call', 'name' => 'store_signals', 'arguments' => ['metric_evidence' => 'low sales']]],
        ])]);

        $result = app(AssistantAgenticTurnService::class)->answer('Why might our low sales be happening this month?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('store_signals', $result['sources'][0]['type']);
        $this->assertSame('2026-12-07', $result['sources'][0]['as_of']);
        $this->assertStringContainsString('isn\'t a proven cause', $result['message']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => ! str_contains(json_encode($request->data()), 'Store signals;')
            && ! str_contains(json_encode($request->data()), 'knowledge_records'));
    }

    public function test_historical_inventory_answers_from_the_snapshot_without_provider_phrasing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Manila'));
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-12-05 00:00:00']);
        AssistantDailySnapshot::factory()->create(['snapshot_date' => '2026-12-07', 'status' => 'final']);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'historical_inventory', 'name' => 'historical_inventory_summary', 'arguments' => [
                'date' => '2026-12-07', 'date_evidence' => 'December 7', 'metric_evidence' => 'inventory',
            ]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('How much inventory did we have on December 7?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('historical_inventory_summary', $result['sources'][0]['type']);
        $this->assertSame('2026-12-07', $result['sources'][0]['as_of']);
        $this->assertStringContainsString('On December 7, 2026 Philippine time', $result['message']);
        $this->assertStringContainsString('0 active products', $result['message']);
        Http::assertSentCount(1);
    }

    public function test_historical_unpaid_yesterday_answers_with_the_observed_caveat_without_provider_phrasing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Manila'));
        DB::table('product_inventory_revisions')->whereNull('product_id')->update(['recorded_at' => '2026-12-05 00:00:00']);
        AssistantDailySnapshot::factory()->create([
            'snapshot_date' => '2026-12-07',
            'unpaid_pending_count' => 2,
            'unpaid_outstanding_balance' => '1180.00',
            'unpaid_accuracy' => 'observed',
            'unpaid_observed_at' => CarbonImmutable::parse('2026-12-07 16:05:00', 'UTC'),
            'status' => 'final',
        ]);
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'historical_unpaid', 'name' => 'historical_unpaid_summary', 'arguments' => [
                'date' => '2026-12-07', 'date_evidence' => 'yesterday', 'metric_evidence' => 'unpaid',
            ]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('What was unpaid yesterday?');

        $this->assertSame('answered', $result['status']);
        $this->assertSame('historical_unpaid_summary', $result['sources'][0]['type']);
        $this->assertStringContainsString('2 pending sales with PHP 1,180.00', $result['message']);
        $this->assertStringContainsString('post-midnight observation, not an exact closing balance', $result['message']);
        Http::assertSentCount(1);
    }

    public function test_a_historical_tool_call_without_matching_date_evidence_asks_for_the_exact_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'historical_inventory', 'name' => 'historical_inventory_summary', 'arguments' => [
                'date' => '2026-12-07', 'date_evidence' => '', 'metric_evidence' => 'inventory',
            ]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Show me the inventory for that day.');

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('Which exact day', $result['message']);
        $this->assertSame('historical_date', $result['visit_context']['pending']);
        $this->assertSame('historical_inventory_summary', $result['visit_context']['intent']);
        $this->assertArrayNotHasKey('download', $result);
        Http::assertSentCount(1);
    }

    public function test_historical_unpaid_pdf_request_is_explained_instead_of_substituting_current_balances(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Manila'));
        Http::fakeSequence()
            ->push(['status' => 'completed', 'steps' => [['type' => 'function_call', 'id' => 'historical_unpaid_pdf', 'name' => 'assistant_report', 'arguments' => [
                'format' => 'pdf', 'sections' => ['inventory_totals', 'unpaid_balances'], 'as_of' => '2026-12-07',
                'metric_evidence' => 'unpaid PDF for December 7',
            ]]]]);

        $result = app(AssistantAgenticTurnService::class)->answer('Create a PDF of unpaid balances for December 7.');

        $this->assertSame('clarification', $result['status']);
        $this->assertStringContainsString('unpaid balances can\'t be worked out exactly after the day has ended', $result['message']);
        $this->assertArrayNotHasKey('download', $result);
        $this->assertSame('scope_goal', $result['visit_context']['pending']);
        Http::assertSentCount(1);
    }
}
