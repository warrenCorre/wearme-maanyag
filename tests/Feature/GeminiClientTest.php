<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Services\GeminiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use LogicException;
use Tests\Support\FakeGeminiClient;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'test-api-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.embedding_model' => 'gemini-embedding-001',
        ]);

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    public function test_it_sends_text_generation_request_and_returns_model_output(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            ['type' => 'text', 'text' => 'Synthetic answer.'],
                        ],
                    ],
                ],
            ]),
        ]);

        $answer = app(GeminiClient::class)->generateText(
            'Summarize synthetic inventory.',
            'Use only supplied facts.',
        );

        $this->assertSame('Synthetic answer.', $answer);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
            && $request->hasHeader('x-goog-api-key', 'test-api-key')
            && $request['model'] === 'gemini-3.5-flash-lite'
            && $request['input'] === 'Summarize synthetic inventory.'
            && $request['system_instruction'] === 'Use only supplied facts.'
            && $request['store'] === false
        );
    }

    public function test_stateless_tool_interaction_preserves_steps_and_disables_provider_storage(): void
    {
        $steps = [['type' => 'thought', 'signature' => 'fictional-signature'], ['type' => 'function_call', 'id' => 'call_1', 'name' => 'sales_summary', 'arguments' => ['period' => 'today']]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['status' => 'completed', 'steps' => $steps])]);
        $input = [['type' => 'user_input', 'content' => [['type' => 'text', 'text' => 'Fictional sale question']]]];
        $tools = [['type' => 'function', 'name' => 'sales_summary', 'description' => 'Read aggregate sales', 'parameters' => ['type' => 'object', 'properties' => ['period' => ['type' => 'string']]]]];

        $result = app(GeminiClient::class)->interactWithTools($input, $tools, 'Use verified tools.');

        $this->assertSame($steps, $result);
        Http::assertSent(fn (Request $request): bool => $request['store'] === false
            && $request['input'] === $input
            && $request['tools'] === $tools
            && $request['generation_config']['tool_choice'] === 'auto'
            && ! isset($request['previous_interaction_id']));
    }

    public function test_a_bounded_recheck_can_require_a_function_proposal(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'requires_action',
            'steps' => [['type' => 'function_call', 'id' => 'report_1', 'name' => 'assistant_report', 'arguments' => ['format' => 'pdf']]],
        ])]);
        $tools = [['type' => 'function', 'name' => 'assistant_report', 'description' => 'Fictional report', 'parameters' => ['type' => 'object', 'properties' => []]]];

        app(GeminiClient::class)->interactWithTools([], $tools, 'Select a report.', requireToolCall: true);

        Http::assertSent(fn (Request $request): bool => $request['generation_config']['tool_choice'] === 'any'
            && $request['tools'] === $tools
            && $request['store'] === false);
    }

    public function test_agentic_tool_request_retries_one_fast_service_failure_within_its_budget(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Synthetic outage']], 503)
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"kind":"chat","reply":"Hi!"}']]]]])]);

        $steps = app(GeminiClient::class)->interactWithTools([], [], 'Fictional chat.', timeoutSeconds: 7, retryTransient: true);

        $this->assertSame('model_output', $steps[0]['type']);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_agentic_request_retries_one_fast_connection_failure_within_its_budget(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->pushFailedConnection('Synthetic connection failure')
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Synthetic reply.']]]]])]);

        $answer = app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7, retryTransient: true);

        $this->assertSame('Synthetic reply.', $answer);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_agentic_request_does_not_retry_connection_failure_when_budget_is_too_short(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection('Synthetic connection failure')]);

        $this->expectException(ConnectionException::class);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 2, retryTransient: true);
        } finally {
            Http::assertSentCount(1);
            Sleep::assertSleptTimes(0);
        }
    }

    public function test_a_retrying_request_keeps_time_for_its_second_attempt(): void
    {
        Sleep::fake();
        $timeouts = [];
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return count($timeouts) === 1
                ? Http::failedConnection()
                : Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Synthetic reply.']]]]]);
        }]);

        $this->assertSame('Synthetic reply.', app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 11, retryTransient: true));
        $this->assertSame(7, $timeouts[0]);
        $this->assertCount(2, $timeouts);
    }

    public function test_a_connection_that_never_opened_is_given_up_early_and_may_be_tried_twice_more(): void
    {
        Sleep::fake();
        $options = [];
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request, array $sent) use (&$options) {
            $options[] = $sent;

            return count($options) < 3
                ? Http::failedConnection('cURL error 28: Connection timed out after 4001 milliseconds')
                : Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Synthetic reply.']]]]]);
        }]);

        $this->assertSame('Synthetic reply.', app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 18, retryTransient: true));
        $this->assertCount(3, $options);
        $this->assertSame(4, $options[0]['connect_timeout']);
        $this->assertSame('v4', $options[0]['force_ip_resolve']);
    }

    public function test_a_slow_reply_is_still_tried_only_once_more(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received')]);

        $this->expectException(ConnectionException::class);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 18, retryTransient: true);
        } finally {
            Http::assertSentCount(2);
        }
    }

    public function test_agentic_text_request_retries_a_429_only_with_a_short_explicit_delay(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Synthetic rate limit']], 429, ['Retry-After' => '1'])
            ->push(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Synthetic reply.']]]]])]);

        $answer = app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7, retryTransient: true);

        $this->assertSame('Synthetic reply.', $answer);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_agentic_request_does_not_retry_a_429_without_a_short_retry_after(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic daily quota']], 429)]);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7, retryTransient: true);
            $this->fail('Expected the quota response to fail.');
        } catch (RequestException $exception) {
            $this->assertSame(429, $exception->response->status());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    public function test_agentic_request_does_not_retry_a_429_with_a_delay_outside_the_turn_budget(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic longer limit']], 429, ['Retry-After' => '30'])]);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7, retryTransient: true);
            $this->fail('Expected the rate limit to remain unavailable.');
        } catch (RequestException $exception) {
            $this->assertSame(429, $exception->response->status());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    public function test_ordinary_text_request_does_not_gain_an_automatic_retry(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic outage']], 503)]);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7);
            $this->fail('Expected the ordinary request to fail.');
        } catch (RequestException $exception) {
            $this->assertSame(503, $exception->response->status());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    public function test_agentic_request_does_not_retry_a_bad_request(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic bad request']], 400)]);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 7, retryTransient: true);
            $this->fail('Expected the bad request to fail.');
        } catch (RequestException $exception) {
            $this->assertSame(400, $exception->response->status());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    public function test_agentic_request_skips_retry_when_the_remaining_budget_is_too_short(): void
    {
        Sleep::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Synthetic outage']], 503)]);

        try {
            app(GeminiClient::class)->generateText('Fictional question', timeoutSeconds: 2, retryTransient: true);
            $this->fail('Expected the service failure to remain unavailable.');
        } catch (RequestException $exception) {
            $this->assertSame(503, $exception->response->status());
        }

        Http::assertSentCount(1);
        Sleep::assertSleptTimes(0);
    }

    public function test_tool_interaction_accepts_provider_action_status_only_with_a_function_call(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'requires_action', 'steps' => [['type' => 'function_call', 'id' => 'call_1', 'name' => 'inventory_summary', 'arguments' => (object) []]],
        ])]);

        $steps = app(GeminiClient::class)->interactWithTools([['type' => 'user_input', 'content' => 'Fictional inventory question']], [], 'Use verified tools.');

        $this->assertSame('function_call', $steps[0]['type']);
    }

    public function test_it_sends_a_structured_response_format_when_a_schema_is_supplied(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
                'status' => 'completed',
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            ['type' => 'text', 'text' => '{"answer":"Synthetic answer."}'],
                        ],
                    ],
                ],
            ]),
        ]);

        $schema = [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string'],
            ],
            'required' => ['answer'],
        ];

        $answer = app(GeminiClient::class)->generateText(
            'Summarize synthetic inventory.',
            'Use only supplied facts.',
            $schema,
        );

        $this->assertSame('{"answer":"Synthetic answer."}', $answer);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/interactions'
            && $request['response_format']['type'] === 'text'
            && $request['response_format']['mime_type'] === 'application/json'
            && $request['response_format']['schema'] === $schema
        );
    }

    public function test_it_sends_embedding_request_and_returns_vector_values(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent' => Http::response([
                'embedding' => ['values' => [0.125, -0.25, 0.5]],
            ]),
        ]);

        $embedding = app(GeminiClient::class)->embedContent('Synthetic product description.');

        $this->assertSame([0.125, -0.25, 0.5], $embedding);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent'
            && $request->hasHeader('x-goog-api-key', 'test-api-key')
            && $request['content']['parts'][0]['text'] === 'Synthetic product description.'
            && $request['taskType'] === 'RETRIEVAL_DOCUMENT'
            && ! isset($request['embedContentConfig'])
        );
    }

    public function test_it_rejects_requests_when_the_api_key_is_not_configured(): void
    {
        config(['services.gemini.api_key' => '']);

        try {
            app(GeminiClient::class)->generateText('Synthetic prompt.');
            $this->fail('Expected missing API key to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('The Gemini API key is not configured.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_local_opt_in_uses_only_a_verified_sales_context_without_http_requests(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['services.gemini.demo_fake' => true]);
        (new AppServiceProvider($this->app))->register();
        $context = [
            'sales' => ['period' => 'daily', 'date' => '2026-11-14', 'summary' => [
                'transaction_count' => 2, 'total_sales' => 350.0,
            ]],
            'allowed_sources' => [['type' => 'sales', 'label' => 'Sales summary', 'as_of' => '2026-11-14']],
        ];

        $client = app(GeminiClient::class);
        $reply = $client->generateText("Verified system context (JSON):\n".json_encode($context), null, [
            'properties' => ['answer' => ['type' => 'string']],
        ]);
        $style = $client->generateText('Current safe topic: clarification / sales_goal.', null, [
            'properties' => ['style' => ['type' => 'string']],
        ]);

        $this->assertInstanceOf(FakeGeminiClient::class, $client);
        $this->assertSame([
            'answer' => 'Recorded sales for daily on 2026-11-14: 2 transactions totaling PHP 350.',
            'answer_type' => 'fact',
            'sources' => $context['allowed_sources'],
            'confidence' => 'high',
            'refusal' => false,
        ], json_decode($reply, true));
        $this->assertSame('{"style":"warm","suggested_skill":"none"}', $style);
        Http::assertNothingSent();
    }

    public function test_demo_fake_is_not_bound_without_local_opt_in(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['services.gemini.demo_fake' => false]);
        (new AppServiceProvider($this->app))->register();

        $this->assertSame(GeminiClient::class, get_class(app(GeminiClient::class)));
        Http::assertNothingSent();
    }

    public function test_demo_fake_fails_closed_outside_local_instead_of_using_live_client(): void
    {
        config(['services.gemini.demo_fake' => true]);

        try {
            (new AppServiceProvider($this->app))->register();
            $this->fail('Expected DEMO fake startup to be blocked outside local.');
        } catch (LogicException $exception) {
            $this->assertSame('The local Assistant demo fake cannot be started. No provider request was made.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_local_demo_fake_rejects_unsupported_provider_requests_without_http(): void
    {
        $fake = new FakeGeminiClient;

        try {
            $fake->generateText('Unsupported DEMO request.', null, ['properties' => ['intent' => ['type' => 'string']]]);
            $this->fail('Expected unsupported request to be refused.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The DEMO fake supports only verified answers, clarification styles, and fixed screened classifier turns.', $exception->getMessage());
        }

        try {
            $fake->embedContent('Fictional embedding.');
            $this->fail('Expected embedding request to be refused.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The DEMO fake never generates embeddings.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_demo_classifier_only_accepts_fixed_screened_previous_month_sales_turns(): void
    {
        $fake = new FakeGeminiClient;
        $schema = ['properties' => [
            'intent' => ['enum' => ['none', 'sales_summary']],
            'period' => ['enum' => ['none', 'last month']],
        ]];

        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Current screened store turn: could we talk about how our sales are doing last month',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            $schema,
        ));
        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Current screened store turn: how did our sales go last month',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            $schema,
        ));
        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Verified topic label: sales. Current screened store turn: could you show the last month too',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            $schema,
        ));
        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Verified topic label: sales. Current screened store turn: how did we do last month',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            $schema,
        ));

        $this->expectException(\RuntimeException::class);
        $fake->generateText('Current screened store turn: sales last month for customer ana', null, $schema);
    }

    public function test_demo_classifier_accepts_only_fixed_new_descriptive_turns_with_the_approved_schema(): void
    {
        $fake = new FakeGeminiClient;
        $instruction = 'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.';
        $schema = ['properties' => [
            'intent' => ['enum' => ['none', 'sales_summary', 'low_stock']],
            'period' => ['enum' => ['none', 'last month']],
        ]];

        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Current screened store turn: how are our sales descriptor last month', $instruction, $schema,
        ));
        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Current screened store turn: how did our sales descriptor last month', $instruction, $schema,
        ));
        $this->assertSame('{"intent":"low_stock","period":"none"}', $fake->generateText(
            'Current screened store turn: which items are running descriptor low', $instruction, $schema,
        ));

        try {
            $fake->generateText('Current screened store turn: how are our sales performing for ana', $instruction, $schema);
            $this->fail('Expected the DEMO fake to reject a private turn.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('DEMO fake supports only', $exception->getMessage());
        }

        try {
            $fake->generateText('Current screened store turn: how did our sales fare last month', $instruction, $schema);
            $this->fail('Expected the DEMO fake to refuse unredacted unfamiliar wording.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('DEMO fake supports only', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_demo_fake_only_classifies_fixed_summary_turns_and_requires_inventory_totals(): void
    {
        $fake = new FakeGeminiClient;
        $instruction = 'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.';
        $schema = ['properties' => [
            'intent' => ['enum' => ['sales_summary', 'inventory_summary']],
            'period' => ['enum' => ['none', 'last month']],
        ]];

        $this->assertSame('{"intent":"sales_summary","period":"last month"}', $fake->generateText(
            'Current screened store turn: summarize sales last month', $instruction, $schema,
        ));
        $this->assertSame('{"intent":"inventory_summary","period":"none"}', $fake->generateText(
            'Current screened store turn: summarize inventory', $instruction, $schema,
        ));

        try {
            $fake->generateText('Current screened store turn: what does our inventory look like', $instruction, $schema);
            $this->fail('Expected the DEMO fake to reject wording outside its fixed prompts.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('DEMO fake supports only', $exception->getMessage());
        }

        $prompt = "Verified system context (JSON):\n".json_encode([
            'allowed_sources' => [['type' => 'inventory', 'label' => 'Inventory summary', 'as_of' => '2026-11-16']],
        ], JSON_THROW_ON_ERROR);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Only verified inventory summaries');
        $fake->generateText($prompt, null, ['properties' => ['answer' => ['type' => 'string']]]);
    }

    public function test_demo_natural_classifier_uses_only_fixed_fictional_cases_and_the_complete_schema(): void
    {
        $client = new FakeGeminiClient;
        $schema = [
            'properties' => [
                'intent' => ['enum' => ['sales_summary', 'store_goal', 'low_stock']],
                'period' => ['enum' => ['none', 'last month', 'last week', 'yesterday']],
                'scope' => ['enum' => ['overall']],
            ],
            'required' => ['intent', 'period', 'scope'],
        ];
        $instruction = 'Interpret English and Cebuano by meaning.';

        $this->assertSame('{"intent":"sales_summary","period":"yesterday","scope":"overall"}', $client->generateText(
            'Current screened store turn: pila atong halin gahapon', $instruction, $schema,
        ));
        $this->assertSame('{"intent":"store_goal","period":"last month","scope":"overall"}', $client->generateText(
            'Current screened store turn: give me the big picture on how the shop did last month', $instruction, $schema,
        ));
        $this->assertSame('{"intent":"sales_summary","period":"last month","scope":"overall"}', $client->generateText(
            'Validated pending period: last month. Current screened store turn: sales totals', $instruction, $schema,
        ));

        foreach ([
            ['Current screened store turn: what flew off the rack for ana', $schema],
            ['Current screened store turn: pila atong halin gahapon', ['properties' => ['scope' => []]]],
        ] as [$prompt, $invalidSchema]) {
            try {
                $client->generateText($prompt, $instruction, $invalidSchema);
                $this->fail('The strict DEMO classifier must reject unexpected prompts or schemas.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('DEMO natural classifier', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_demo_fake_classifies_low_stock_and_uses_only_verified_demo_inventory(): void
    {
        $fake = new FakeGeminiClient;
        $this->assertSame('{"intent":"low_stock","period":"none"}', $fake->generateText(
            'Current screened store turn: which items are running low',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            ['properties' => ['intent' => ['enum' => ['low_stock']], 'period' => ['enum' => ['none']]]],
        ));

        $source = ['type' => 'inventory', 'label' => 'Low-stock products', 'as_of' => '2026-11-15'];
        $prompt = "Verified system context (JSON):\n".json_encode([
            'inventory' => ['low_stock_products' => [
                ['product_name' => 'DEMO Cotton Tee', 'quantity' => 0, 'low_stock_threshold' => 2],
            ]],
            'allowed_sources' => [$source],
        ], JSON_THROW_ON_ERROR);
        $answer = json_decode($fake->generateText($prompt, null, ['properties' => ['answer' => ['type' => 'string']]]), true);

        $this->assertSame('Recorded low-stock products: DEMO Cotton Tee (0 units).', $answer['answer']);
        $this->assertSame([$source], $answer['sources']);
        Http::assertNothingSent();
    }

    public function test_demo_fake_classifies_populated_best_sellers_without_forwarding_the_rankings_to_intent(): void
    {
        $fake = new FakeGeminiClient;
        $this->assertSame('{"intent":"best_sellers","period":"none"}', $fake->generateText(
            'Current screened store turn: list best selling products',
            'Never provide an answer, store fact, customer detail, identifier, action, SQL, extra field, or new skill.',
            ['properties' => ['intent' => ['enum' => ['best_sellers']], 'period' => ['enum' => ['none']]]],
        ));
        $source = ['type' => 'best_sellers', 'label' => 'Best sellers', 'as_of' => '2026-11-15'];
        $prompt = "Verified system context (JSON):\n".json_encode([
            'best_sellers' => [['product_name' => 'DEMO Cotton Tee', 'units_sold' => 3, 'sales_total' => 30.0]],
            'allowed_sources' => [$source],
        ], JSON_THROW_ON_ERROR);
        $answer = json_decode($fake->generateText($prompt, null, ['properties' => ['answer' => ['type' => 'string']]]), true);

        $this->assertSame('Recorded best sellers from paid sales: DEMO Cotton Tee (3 paid units).', $answer['answer']);
        $this->assertSame([$source], $answer['sources']);
        $oneUnitPrompt = "Verified system context (JSON):\n".json_encode([
            'best_sellers' => [['product_name' => 'DEMO Vintage Scarf', 'units_sold' => 1, 'sales_total' => 10.0]],
            'allowed_sources' => [$source],
        ], JSON_THROW_ON_ERROR);
        $oneUnitAnswer = json_decode($fake->generateText($oneUnitPrompt, null, ['properties' => ['answer' => ['type' => 'string']]]), true);
        $this->assertSame('Recorded best sellers from paid sales: DEMO Vintage Scarf (1 paid unit).', $oneUnitAnswer['answer']);
        Http::assertNothingSent();
    }
}
