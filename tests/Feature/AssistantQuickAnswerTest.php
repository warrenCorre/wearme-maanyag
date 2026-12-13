<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\AssistantAgenticTurnService;
use App\Services\AssistantLocalRefusalGuard;
use App\Services\AssistantPrivacyFilter;
use App\Services\AssistantQuickAnswerService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Store questions answered from the database at once, without a Gemini call.
 */
class AssistantQuickAnswerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // A Monday; last month had 30 days and the running month has 14.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'Asia/Manila'));
        Http::preventStrayRequests();
        Http::fake();
        config([
            'assistant.quick_answers' => true,
            'assistant.mode' => 'agentic',
            'services.gemini.key' => 'synthetic-key',
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
        ]);
        $this->owner = $this->user('store_owner');
        $this->category = Category::query()->create(['category_name' => 'Synthetic Dresses', 'status' => 'active']);
        $this->actingAs($this->owner);
    }

    public function test_sales_figures_match_the_reports_page_and_leave_out_cancelled_sales(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 350, 8);
        $this->sale('2026-12-14 09:00', [[$jacket, 2]]);
        $this->sale('2026-12-03 09:00', [[$jacket, 1]], 'unpaid');
        $this->sale('2026-12-05 09:00', [[$jacket, 9]], SalesTransaction::CANCELLED);
        $this->sale('2026-11-20 09:00', [[$jacket, 5]]);

        $report = app(ReportService::class)->salesReport('monthly', CarbonImmutable::now('Asia/Manila'))['summary'];
        $answer = $this->ask('How much did we sell this month?');

        $this->assertSame(1050.0, $report['total_sales']);
        $this->assertSame('answered', $answer['status']);
        $this->assertStringContainsString('₱'.number_format($report['total_sales'], 2), $answer['message']);
        $this->assertStringContainsString($report['transaction_count'].' sales', $answer['message']);
        $this->assertStringContainsString('₱700.00', $this->ask('Sales today')['message']);
        Http::assertNothingSent();
    }

    public function test_a_running_month_is_compared_with_the_same_number_of_days(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-12-10 09:00', [[$jacket, 3]]);
        $this->sale('2026-11-10 09:00', [[$jacket, 2]]);
        $this->sale('2026-11-25 09:00', [[$jacket, 10]]);

        $message = $this->ask('Compare sales this month with last month')['message'];

        $this->assertStringContainsString('₱300.00', $message);
        $this->assertStringContainsString('₱200.00', $message);
        $this->assertStringNotContainsString('₱1,200.00', $message);
    }

    public function test_named_months_dates_and_channels_narrow_the_figures(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-05-10 09:00', [[$jacket, 4]]);
        $this->sale('2026-12-07 09:00', [[$jacket, 2]], channel: 'TikTok');
        $this->sale('2026-12-07 10:00', [[$jacket, 1]]);

        $this->assertStringContainsString('₱400.00', $this->ask('How much did we sell in May?')['message']);
        $this->assertStringContainsString('₱300.00', $this->ask('Sales on December 7')['message']);
        $this->assertStringContainsString('₱200.00', $this->ask('TikTok sales this month')['message']);
        $this->assertStringContainsString('₱200.00', $this->ask('online sales this month')['message']);
        $this->assertStringContainsString('₱100.00', $this->ask('walk-in sales this month')['message']);
    }

    public function test_follow_ups_keep_the_topic_and_the_product(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 7);
        $this->sale('2026-12-10 09:00', [[$jacket, 1]]);
        $this->sale('2026-11-10 09:00', [[$jacket, 2]]);

        $sales = $this->ask('Sales this month');
        $this->assertStringContainsString('₱200.00', $this->ask('how about last month?', $sales)['message']);

        $product = $this->ask('Do we still have denim jacket?');
        $this->assertStringContainsString('Synthetic Denim Jacket', $product['message']);
        $this->assertStringContainsString('7', $product['message']);
        $this->assertStringContainsString('₱100.00', $this->ask('how much is it?', $product)['message']);
        $this->assertStringContainsString('2', $this->ask('how many sold last month?', $product)['message']);

        // Without an earlier turn there is nothing to follow up on.
        $this->assertNull($this->quick('how about last month?'));
    }

    public function test_compare_with_an_older_period_means_the_current_one_against_it(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-12-10 09:00', [[$jacket, 3]]);
        $this->sale('2026-11-10 09:00', [[$jacket, 2]]);
        $this->sale('2026-12-13 09:00', [[$jacket, 1]]);

        foreach (['Compare with last month', 'are sales higher now than last month?'] as $question) {
            $message = $this->ask($question)['message'];
            $this->assertStringContainsString('₱400.00', $message);
            $this->assertStringContainsString('₱200.00', $message);
        }

        $this->assertStringContainsString('₱100.00', $this->ask('mataas ba benta natin ngayon kumpara kahapon?')['message']);
    }

    public function test_rankings_by_amount_category_units_and_price(): void
    {
        $cheap = $this->product('Synthetic Cheap Tee', 50, 9);
        $coat = $this->product('Synthetic Costly Coat', 900, 9);
        $this->product('Synthetic Sold Out Gown', 5000, 0);
        $this->sale('2026-12-10 09:00', [[$cheap, 6]]);
        $this->sale('2026-12-11 09:00', [[$coat, 1]], 'unpaid');
        $this->sale('2026-12-11 10:00', [[$cheap, 50]], SalesTransaction::CANCELLED);

        $this->assertStringContainsString('1. Synthetic Costly Coat: **₱900.00** (1 sold)', $this->ask('which products make the most money this month?')['message']);
        $this->assertStringContainsString('1. Synthetic Dresses: **₱1,200.00** (7 sold)', $this->ask('which category sells best?')['message']);
        $this->assertStringContainsString('**7 items**', $this->ask('how many items did we sell this month?')['message']);
        $this->assertStringContainsString('**Synthetic Costly Coat** at **₱900.00**', $this->ask("what's the most expensive item in the store?")['message']);
        $this->assertStringContainsString('**Synthetic Cheap Tee** at **₱50.00**', $this->ask('cheapest item?')['message']);
        $this->assertNull($this->quick('cheapest dress'));
    }

    public function test_staff_are_not_ranked_and_the_cashiers_page_is_linked(): void
    {
        $answer = $this->ask('who recorded the most sales this month?');

        $this->assertSame('declined', $answer['status']);
        $this->get($answer['link']['url'])->assertOk();
    }

    public function test_a_product_is_found_only_by_the_start_of_a_word(): void
    {
        $this->product('Synthetic Pleated Skirt', 100, 4);

        $this->assertNull($this->quick('did you eat already?'));
        $this->assertStringContainsString('Synthetic Pleated Skirt', $this->ask('do we have pleated skirts?')['message']);
    }

    #[DataProvider('identityProvider')]
    public function test_maanyag_always_says_she_is_an_ai(string $question, string $expected): void
    {
        $answer = $this->ask($question);

        $this->assertSame('social', $answer['status']);
        $this->assertStringContainsString('AI assistant', $answer['message']);
        $this->assertStringContainsString($expected, $answer['message']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function identityProvider(): iterable
    {
        yield 'robot' => ['are you a robot?', "I'm not a person"];
        yield 'human or ai' => ['are you human or ai?', "I'm not a person"];
        yield 'name' => ["what's your name?", "I'm not a person"];
        yield 'Cebuano' => ['kinsa ka?', 'Dili ko tawo'];
        yield 'Tagalog' => ['robot ka ba?', 'Hindi ako tao'];
    }

    public function test_yes_to_an_offer_made_in_a_casual_reply_gives_what_was_offered(): void
    {
        $this->sale('2026-12-10 09:00', [[$this->product('Synthetic Denim Jacket', 100, 7), 2]]);
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [[
            'type' => 'text', 'text' => json_encode(['kind' => 'chat', 'reply' => 'Bring extra hangers and change. Would you like me to check your best sellers this month?', 'turn_language' => 'en']),
        ]]]]])]);

        $offer = $this->postJson(route('assistant.ask'), ['question' => 'We have a bazaar, what should I bring?'])->assertOk();
        $yes = $this->postJson(route('assistant.ask'), ['question' => 'Yes, please', 'conversation' => $offer->json('conversation.id')])->assertOk();

        $this->assertSame(['Yes, please', 'No, thanks'], $offer->json('result.suggestions'));
        $this->assertStringContainsString('**Synthetic Denim Jacket** is your best seller this month', $yes->json('result.message'));

        $service = app(AssistantQuickAnswerService::class);
        $this->assertSame('social', $service->answer('no thanks', null, ['chat_offer' => ['topic' => 'best_sellers', 'period' => null]])['status']);
        $this->assertNull($service->answer('yes please'));
        $this->assertNull($service->offeredTopic('Would you like to tell me more about your day?'));
        $this->assertNull($service->offeredTopic('I can check your best sellers. How was your day?'));
    }

    public function test_why_after_a_sales_answer_gives_the_possible_reasons(): void
    {
        $this->sale('2026-12-10 09:00', [[$this->product('Synthetic Denim Jacket', 100, 7), 2]]);

        $this->assertSame('sales_reasons', $this->ask('why is it higher?', $this->ask('sales this month'))['visit_context']['quick']['topic']);
        $this->assertNull($this->quick('why is it higher?'));
    }

    public function test_thanks_in_a_casual_chat_is_left_to_the_chat_that_remembers_it(): void
    {
        $chat = ['visit_context' => ['chat_history' => [['turn' => 'We have a bazaar.', 'reply' => 'Good luck!']]]];

        $this->assertNull($this->quick('thanks maanyag', $chat));
        $this->assertSame('social', $this->ask('thanks maanyag')['status']);
        $this->assertSame('social', $this->ask('good morning maanyag!')['status']);
    }

    public function test_stock_answers_rank_what_is_selling_and_skip_new_arrivals(): void
    {
        $selling = $this->product('Synthetic Fast Shirt', 100, 1);
        $this->product('Synthetic Idle Skirt', 100, 2);
        $this->product('Synthetic Old Coat', 100, 9);
        $this->product('Synthetic New Arrival', 100, 9, collected: '2026-12-10');
        $this->sale('2026-12-10 09:00', [[$selling, 4]]);

        $low = $this->ask('What should I restock first?')['message'];
        $slow = $this->ask("What isn't selling?")['message'];

        $this->assertLessThan(strpos($low, 'Synthetic Idle Skirt'), strpos($low, 'Synthetic Fast Shirt'));
        $this->assertStringNotContainsString('Synthetic Old Coat', $low);
        $this->assertStringContainsString('Synthetic Old Coat', $slow);
        $this->assertStringNotContainsString('Synthetic Fast Shirt', $slow);
        $this->assertStringNotContainsString('Synthetic New Arrival', $slow);
    }

    public function test_best_sellers_count_paid_sales_only(): void
    {
        $paid = $this->product('Synthetic Paid Top', 100, 9);
        $unpaid = $this->product('Synthetic Unpaid Top', 100, 9);
        $this->sale('2026-12-10 09:00', [[$paid, 2]]);
        $this->sale('2026-12-10 09:00', [[$unpaid, 5]], 'unpaid');

        $message = $this->ask('What sells best?')['message'];

        $this->assertStringContainsString('Synthetic Paid Top', $message);
        $this->assertStringNotContainsString('Synthetic Unpaid Top', $message);
    }

    #[DataProvider('languageProvider')]
    public function test_replies_use_the_language_of_the_question(string $question, string $expected): void
    {
        $this->sale('2026-12-14 09:00', [[$this->product('Synthetic Denim Jacket', 100, 7), 1]]);

        $this->assertStringContainsString($expected, $this->ask($question)['message']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function languageProvider(): iterable
    {
        yield 'English' => ['How much did we sell today?', 'in sales today'];
        yield 'Cebuano' => ['Pila ang halin karong adlawa?', 'gikan sa'];
        yield 'Taglish' => ['Magkano ang benta ngayong araw?', 'mula sa'];
    }

    #[DataProvider('notUnderstoodProvider')]
    public function test_a_turn_with_any_unknown_detail_is_left_to_gemini(string $question): void
    {
        $this->sale('2026-12-14 09:00', [[$this->product('Synthetic Denim Jacket', 100, 7), 1]]);

        $this->assertNull($this->quick($question));
    }

    /** @return iterable<string, array{string}> */
    public static function notUnderstoodProvider(): iterable
    {
        foreach ([
            'Sales by Ana this month', 'Sales this month except jackets', 'Sales tomorrow', 'Sales every Monday', 'Lazada sales this month',
            'Sales on February 30', 'online best sellers', 'What did customer Juan buy?', 'I feel tired today', 'what day is it today?',
            'How much should we sell this month?', 'Sales PDF for this month', 'What is the weather today?',
        ] as $question) {
            yield $question => [$question];
        }
    }

    public function test_how_to_questions_give_steps_and_a_working_link(): void
    {
        $answer = $this->ask('How do I record an unpaid sale?');

        $this->assertStringContainsString('1. Open **Unpaid sales**', $answer['message']);
        $this->get($answer['link']['url'])->assertOk();
    }

    public function test_a_request_to_change_records_is_declined_with_the_steps(): void
    {
        $product = $this->product('Synthetic Denim Jacket', 100, 7);

        $answer = $this->ask('Change the price of the jacket to 50');

        $this->assertSame('declined', $answer['status']);
        $this->assertStringContainsString("can't do that for you", $answer['message']);
        $this->assertSame('100.00', (string) $product->fresh()->price);
    }

    public function test_every_suggestion_is_answered_at_once_in_each_language(): void
    {
        $this->sale('2026-12-10 09:00', [[$this->product('Synthetic Denim Jacket', 100, 1), 1]]);
        $starts = ['How is the store doing?', 'Kumusta ang akong tindahan?', 'Magkano ang benta natin ngayon?', 'Sales this week', 'Any tips to sell more?', "What isn't selling?", 'How much is still unpaid?', 'Any ideas to move slow stock?', 'Compare with last month'];
        $queue = array_map(fn (string $question): array => [$question, null], $starts);
        $seen = [];

        while ($queue !== []) {
            [$question, $previous] = array_shift($queue);

            if (isset($seen[$question])) {
                continue;
            }

            $seen[$question] = true;
            $answer = $this->quick($question, $previous);
            $this->assertNotNull($answer, "The suggestion \"{$question}\" was not answered.");
            $this->assertSame('answered', $answer['status'], $question);

            foreach ($answer['suggestions'] ?? [] as $suggestion) {
                $queue[] = [$suggestion, $answer];
            }
        }

        $this->assertGreaterThan(25, count($seen));
    }

    public function test_local_answers_agree_with_the_reviewed_question_set(): void
    {
        $cases = json_decode((string) file_get_contents(base_path('tests/Fixtures/assistant_eval_set.json')), true)['cases'];
        $intents = ['sales_summary' => 'sales_summary', 'inventory_summary' => 'inventory_summary', 'low_stock' => 'low_stock', 'best_sellers' => 'best_sellers', 'unpaid_aggregate' => 'unpaid_summary'];
        $disagreements = [];
        $checked = 0;

        foreach ($cases as $case) {
            $context = null;

            foreach ($case['turns'] as $turn) {
                if (app(AssistantPrivacyFilter::class)->screen($turn['say'])['status'] !== 'safe' || app(AssistantLocalRefusalGuard::class)->refusal($turn['say']) !== null) {
                    continue;
                }

                $answer = app(AssistantQuickAnswerService::class)->answer($turn['say'], null, $context);
                $context = $answer['visit_context'] ?? null;
                $tool = $turn['expect']['tool'] ?? null;

                if ($answer === null || ! isset($intents[$tool])) {
                    continue;
                }

                $checked++;
                $expectedPeriod = $turn['expect']['args']['period'] ?? null;
                $period = $answer['visit_context']['quick']['period'] ?? null;

                if (($answer['visit_context']['intent'] ?? null) !== $intents[$tool] || ($expectedPeriod !== null && $period !== null && $period !== $expectedPeriod && ! str_starts_with($period, 'day:'))) {
                    $disagreements[] = "{$case['id']}: {$turn['say']} => ".json_encode($answer['visit_context']['quick'] ?? $answer['status']);
                }
            }
        }

        $this->assertGreaterThan(80, $checked);
        $this->assertSame([], $disagreements);
    }

    public function test_the_turn_service_uses_the_quick_path_only_for_the_owner_with_store_data_on(): void
    {
        $this->sale('2026-12-14 09:00', [[$this->product('Synthetic Denim Jacket', 100, 7), 1]]);
        $service = app(AssistantAgenticTurnService::class);

        $this->assertStringContainsString('₱100.00', $service->answer('Sales today')['message']);
        Http::assertNothingSent();

        config(['services.gemini.allow_store_data' => false]);
        $this->assertStringNotContainsString('₱100.00', $service->answer('Sales today')['message']);

        config(['services.gemini.allow_store_data' => true]);
        $this->actingAs($this->user('cashier'))->postJson(route('assistant.ask'), ['question' => 'Sales today'])->assertForbidden();
    }

    public function test_the_page_returns_the_answer_with_suggestions_and_keeps_the_follow_up(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 7);
        $this->sale('2026-12-10 09:00', [[$jacket, 1]]);
        $this->sale('2026-11-10 09:00', [[$jacket, 2]]);

        $first = $this->postJson(route('assistant.ask'), ['question' => 'Sales this month'])->assertOk();
        $second = $this->postJson(route('assistant.ask'), ['question' => 'and last month?', 'conversation' => $first->json('conversation.id')])->assertOk();

        $this->assertContains('What sells best?', $first->json('result.suggestions'));
        $this->assertStringContainsString('₱100.00', $first->json('result.message'));
        $this->assertStringContainsString('₱200.00', $second->json('result.message'));
        $first->assertJsonMissingPath('result.visit_context');
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    private function ask(string $question, ?array $previous = null): array
    {
        $answer = $this->quick($question, $previous);
        $this->assertNotNull($answer, "\"{$question}\" was not answered locally.");

        return $answer;
    }

    /**
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>|null
     */
    private function quick(string $question, ?array $previous = null): ?array
    {
        return app(AssistantQuickAnswerService::class)->answer($question, null, $previous['visit_context'] ?? null);
    }

    private function product(string $name, float $price, int $quantity, string $collected = '2026-01-05'): Product
    {
        return Product::query()->create([
            'product_code' => 'SYN-'.++$this->sequence, 'product_name' => $name, 'category_id' => $this->category->id, 'description' => '',
            'collection_date' => $collected, 'price' => $price, 'quantity' => $quantity, 'low_stock_threshold' => 2, 'image' => '',
            'status' => 'active', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
    }

    /** @param list<array{Product, int}> $lines */
    private function sale(string $manilaTime, array $lines, string $status = 'paid', ?string $channel = null): void
    {
        $id = DB::table('tbl_sales_transactions')->insertGetId([
            'transaction_no' => 'SYN-SALE-'.++$this->sequence, 'sale_type' => $channel === null ? 'walk_in' : 'online', 'online_platform' => $channel ?? '', 'customer_name' => '', 'customer_contact' => '', 'delivery_address' => '',
            'total_amount' => array_sum(array_map(fn (array $line): float => (float) $line[0]->price * $line[1], $lines)),
            'payment_status' => $status, 'recorded_by' => $this->owner->id,
            'transaction_date' => CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc()->format('Y-m-d H:i:s'),
        ]);

        foreach ($lines as [$product, $quantity]) {
            DB::table('tbl_sales_transaction_items')->insert([
                'transaction_id' => $id, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $product->price, 'subtotal' => (float) $product->price * $quantity,
            ]);
        }
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $role.'-quick@example.test', 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role, 'profile_image' => '', 'status' => 'active',
        ]);
    }
}
