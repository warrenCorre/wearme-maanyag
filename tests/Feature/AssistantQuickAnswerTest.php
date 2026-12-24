<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\Assistant\AssistantAgenticTurnService;
use App\Services\Assistant\AssistantAnswerService;
use App\Services\Assistant\AssistantLocalRefusalGuard;
use App\Services\Assistant\AssistantPrivacyFilter;
use App\Services\Assistant\AssistantQuickAnswerService;
use App\Services\Assistant\AssistantSafeChatService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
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

    public function test_selling_patterns_come_from_philippine_weekdays_and_hours(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 50);
        $this->sale('2026-12-01 14:10', [[$jacket, 1]]);
        $this->sale('2026-12-05 14:30', [[$jacket, 6]]);
        $this->sale('2026-12-12 14:45', [[$jacket, 4]]);
        // 12:30 AM on Sunday in the Philippines is still Saturday in UTC.
        $this->sale('2026-12-13 00:30', [[$jacket, 1]]);
        $this->sale('2026-12-12 09:00', [[$jacket, 9]], SalesTransaction::CANCELLED);

        $days = $this->ask('Which day of the week do people usually buy the most?')['message'];
        $this->assertStringContainsString('**Saturday** is usually your strongest day', $days);
        $this->assertStringContainsString('**Saturday**: ₱500.00 on average (2 sales)', $days);
        $this->assertStringContainsString('**Sunday**: ₱50.00 on average (1 sale)', $days);
        $this->assertStringContainsString('only 4 sales', $days);

        // Dec 1-14 has four weekend days and ten weekdays.
        $weekends = $this->ask('Do we sell more on weekends?')['message'];
        $this->assertStringContainsString('**Weekends are stronger**', $weekends);
        $this->assertStringContainsString('₱275.00 a day', $weekends);
        $this->assertStringContainsString('₱10.00 a day', $weekends);

        $hours = $this->ask('What time do most people buy?')['message'];
        $this->assertStringContainsString('**2 PM–3 PM** is your busiest time', $hours);
        $this->assertStringContainsString('**12 AM–1 AM**: 1 sale', $hours);

        $worst = $this->ask('What was our worst day this month?')['message'];
        $this->assertStringContainsString('Sunday, December 13', $worst);
        $this->assertStringContainsString('**10** other days had no sales', $worst);
    }

    public function test_a_price_limit_narrows_products_and_is_kept_for_the_follow_up(): void
    {
        $this->product('Synthetic Short Dress', 250, 3);
        $this->product('Synthetic Long Dress', 450, 2);
        $this->product('Synthetic Sold Dress', 200, 0);
        $skirts = Category::query()->create(['category_name' => 'Synthetic Skirts', 'status' => 'active']);
        $this->product('Synthetic Pleated One', 280, 4)->update(['category_id' => $skirts->id]);

        $dresses = $this->ask('Are there any dresses left under 300 pesos?');
        $this->assertStringContainsString('Synthetic Short Dress', $dresses['message']);
        $this->assertStringNotContainsString('Synthetic Long Dress', $dresses['message']);
        $this->assertStringNotContainsString('Synthetic Sold Dress', $dresses['message']);
        $this->assertStringNotContainsString('Synthetic Pleated One', $dresses['message']);

        $wider = $this->ask('how about under ₱500?', $dresses)['message'];
        $this->assertStringContainsString('Synthetic Long Dress', $wider);
        $this->assertStringNotContainsString('Synthetic Pleated One', $wider);

        $this->assertStringContainsString('The cheapest is **Synthetic Short Dress**', $this->ask('dresses below 100')['message']);
        $this->assertStringContainsString('Synthetic Pleated One', $this->ask('naa bay sayal nga ubos sa 400')['message']);
        $this->assertStringContainsString('Nothing is in stock at ₱1,000.00 or more', $this->ask('products over 1,000')['message']);
    }

    public function test_sold_new_and_out_of_stock_products_are_listed(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 7);
        $gone = $this->product('Synthetic Gone Tee', 80, 0);
        $this->sale('2026-12-13 09:00', [[$jacket, 2], [$gone, 1]], 'unpaid');
        DB::table('tbl_products')->where('id', $gone->id)->update(['created_at' => '2026-11-01 00:00:00']);

        $sold = $this->ask('What did we sell yesterday?')['message'];
        $this->assertStringContainsString('**Synthetic Denim Jacket**: 2 (₱200.00)', $sold);
        $this->assertStringContainsString('**Synthetic Gone Tee**: 1 (₱80.00)', $sold);

        $out = $this->ask('Which products are out of stock?')['message'];
        $this->assertStringContainsString('Synthetic Gone Tee', $out);
        $this->assertStringNotContainsString('Synthetic Denim Jacket', $out);

        $added = $this->ask('Which products were added this month?')['message'];
        $this->assertStringContainsString('**1** product was added', $added);
        $this->assertStringContainsString('Synthetic Denim Jacket', $added);
    }

    public function test_a_comparison_also_shows_the_whole_earlier_period_when_it_was_cut_short(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-12-10 09:00', [[$jacket, 5]]);
        $this->sale('2026-10-05 09:00', [[$jacket, 2]]);
        $this->sale('2026-10-25 09:00', [[$jacket, 7]]);

        $october = $this->ask("How's business compared to October?")['message'];
        $this->assertStringContainsString('**Oct 1–14**: ₱200.00', $october);
        $this->assertStringContainsString('The whole of Oct 1–31 had ₱900.00', $october);

        // Today is Monday, so this week has one day.
        $this->assertStringContainsString('The whole of Dec 7–13 had ₱500.00', $this->ask('Compare this week and last week')['message']);
    }

    public function test_the_future_is_not_predicted_and_unpaid_dates_stay_on_their_page(): void
    {
        $this->sale('2026-12-10 09:00', [[$this->product('Synthetic Denim Jacket', 100, 20), 14]]);

        $forecast = $this->ask('If sales continue like this how much will we make by the end of the month?')['message'];
        $this->assertStringContainsString("can't predict", $forecast);
        $this->assertStringContainsString('₱100.00 a day', $forecast);

        $unpaid = $this->ask('How much is still owed to us and since when?');
        $this->assertStringContainsString('open **Unpaid sales**', $unpaid['message']);
        $this->get($unpaid['link']['url'])->assertOk();
    }

    public function test_details_without_a_field_are_not_ranked(): void
    {
        $this->product('Synthetic Denim Jacket', 100, 20);

        foreach (['What color of clothes sells best for us?', 'anong size ang pinakamabenta?'] as $question) {
            $answer = $this->ask($question);
            $this->assertSame('declined', $answer['status']);
            $this->assertNotEmpty($answer['suggestions']);
        }
    }

    public function test_a_slow_online_chat_gets_a_clear_reply_with_questions_that_work(): void
    {
        $this->mock(AssistantAnswerService::class, fn (MockInterface $mock) => $mock->shouldReceive('answer')->andReturn([
            'status' => 'unavailable', 'message' => AssistantSafeChatService::TEMPORARY_UNAVAILABLE_MESSAGE,
        ]));

        $reply = $this->postJson(route('assistant.ask'), ['question' => 'Best sellers by Ana this month'])->assertOk();

        $reply->assertJsonPath('result.status', 'unavailable');
        $this->assertStringContainsString("couldn't get an answer", $reply->json('result.message'));
        $this->assertContains('What sells best?', $reply->json('result.suggestions'));

        foreach ($reply->json('result.suggestions') as $suggestion) {
            $this->assertNotNull($this->quick($suggestion), $suggestion);
        }

        $this->assertStringContainsString('Pasensya', $this->postJson(route('assistant.ask'), ['question' => 'Unsa man ang giingon ni Ana gahapon?'])->json('result.message'));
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

    public function test_an_offer_worded_as_a_statement_can_also_be_accepted(): void
    {
        $service = app(AssistantQuickAnswerService::class);

        $this->assertSame('best_sellers', $service->offeredTopic('Post your newest skirts. If you want, I can check your best sellers to see what moves fastest.')['topic'] ?? null);
        $this->assertNull($service->offeredTopic('Post your best sellers this weekend.'));
        $this->assertNull($service->offeredTopic('If you want, take a short break first.'));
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

    #[DataProvider('unpaidItemsProvider')]
    public function test_items_in_unpaid_sales_are_listed_without_customers(string $question, string $expected): void
    {
        $this->unpaidSales();

        $answer = $this->ask($question);

        $this->assertSame('answered', $answer['status']);
        $this->assertStringContainsString($expected, $answer['message']);
        $this->assertStringContainsString('**Synthetic Backpack** × 3', $answer['message']);
        $this->assertStringContainsString('**Synthetic Scarf** × 1', $answer['message']);
        $this->assertStringContainsString('₱600.00', $answer['message']);
        $this->assertStringNotContainsString('Synthetic Paid Top', $answer['message']);
        $this->assertStringNotContainsString('Synthetic Settled Cap', $answer['message']);
        $this->assertStringNotContainsString('Fictional Buyer', $answer['message']);
        $this->assertStringNotContainsString('in stock', $answer['message']);
        $this->get($answer['link']['url'])->assertOk();
        Http::assertNothingSent();
    }

    /** @return iterable<string, array{string, string}> */
    public static function unpaidItemsProvider(): iterable
    {
        foreach ([
            'What items are unpaid', 'What product is unpaid', 'Which items are unpaid?', 'Have specific details about unpaid', 'List unpaid items',
            'what products are in my unpaid sales', 'items not yet paid', 'unpaid sales items', 'Can I ask which items are still unpaid?',
            'Can you not specifically say what product is unpaid, u just said the total amount that are unpaid',
        ] as $question) {
            yield $question => [$question, "aren't fully paid yet"];
        }

        yield 'Cebuano' => ['Unsang mga item ang wala pa mabayri?', 'wala pa mabayri og tibuok'];
        yield 'Taglish' => ['Anong mga item ang hindi pa bayad?', 'hindi pa bayad nang buo'];
    }

    public function test_asking_to_be_specific_after_an_unpaid_answer_lists_the_items(): void
    {
        $this->unpaidSales();
        $total = $this->ask('Unpaid');

        $this->assertStringNotContainsString('Synthetic Backpack', $total['message']);

        foreach (['Be specific', 'what items?', 'You just say 600, so what items in 600', 'more details please'] as $followUp) {
            $this->assertStringContainsString('Synthetic Backpack', $this->ask($followUp, $total)['message'], $followUp);
        }

        $this->assertNull($this->quick('Be specific'));
        $this->assertStringNotContainsString('Synthetic Backpack', $this->ask('how many products do we have', $total)['message']);
    }

    public function test_unpaid_item_wording_does_not_take_over_other_questions(): void
    {
        $this->unpaidSales();

        $this->assertStringNotContainsString('aren\'t fully paid', $this->ask('How much is still unpaid?')['message']);
        $combined = $this->ask('unpaid and inventory')['message'];
        $this->assertStringContainsString('₱600.00', $combined);
        $this->assertStringContainsString('in stock', $combined);

        foreach (['What unpaid items does Juan have?', 'What items are unpaid since October?', 'Which unpaid items are from TikTok?'] as $question) {
            $answer = $this->quick($question);
            $this->assertStringNotContainsString('Synthetic Backpack', $answer['message'] ?? '', $question);
        }
    }

    public function test_no_unpaid_items_gives_the_good_news(): void
    {
        $this->assertStringContainsString('no unpaid balances', $this->ask('What items are unpaid?')['message']);
    }

    public function test_low_sales_compares_with_the_period_before(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-12-14 09:00', [[$jacket, 1]]);
        $this->sale('2026-12-07 09:00', [[$jacket, 3]]);

        foreach (['Low sales this week', 'Are sales low this week?', 'mahina ang benta ngayong linggo', 'hinay ang halin karong semanaha'] as $question) {
            $message = $this->ask($question)['message'];
            $this->assertStringContainsString('₱100.00', $message, $question);
            $this->assertStringContainsString('₱300.00', $message, $question);
        }

        $this->assertStringContainsString('running low', $this->ask('low stock')['message']);
    }

    public function test_yes_after_an_online_unpaid_total_shows_the_items(): void
    {
        $this->unpaidSales();
        $online = ['visit_context' => ['intent' => 'unpaid_summary']];

        foreach (['yes', 'yes please', 'sige', 'show me'] as $reply) {
            $this->assertStringContainsString('Synthetic Backpack', $this->ask($reply, $online)['message'], $reply);
        }

        $this->assertStringNotContainsString('Synthetic Backpack', $this->quick('ok thanks', $online)['message'] ?? '');
    }

    public function test_a_follow_up_question_uses_everyday_words(): void
    {
        $service = app(AssistantQuickAnswerService::class);

        $this->assertStringContainsString('total sales, best sellers', $service->plainQuestion('check the numbers for this week', 'What specific store measure would you like to check for this week?'));
        $this->assertSame('Do you mean your sales, your stock or your unpaid balances?', $service->plainQuestion('wdym', 'Which store area would you like?'));
        $this->assertStringContainsString('hindi pa bayad', $service->plainQuestion('ano naman po', 'Which metric do you mean?'));

        foreach (['Which month did you mean?', 'I can\'t filter by color. Which measure would you like instead?'] as $kept) {
            $this->assertSame($kept, $service->plainQuestion('anything', $kept));
        }
    }

    public function test_an_answer_to_a_follow_up_question_keeps_the_period_already_given(): void
    {
        $jacket = $this->product('Synthetic Denim Jacket', 100, 20);
        $this->sale('2026-12-14 09:00', [[$jacket, 1]]);
        $this->sale('2026-12-03 09:00', [[$jacket, 5]]);
        $asked = ['visit_context' => ['pending' => 'store_goal', 'period' => 'this_week']];

        $message = $this->ask('total sales', $asked)['message'];

        $this->assertStringContainsString('₱100.00', $message);
        $this->assertStringNotContainsString('₱600.00', $message);
        $this->assertSame('last_month', $this->ask('sales last month', $asked)['visit_context']['quick']['period']);
    }

    public function test_a_follow_up_question_about_unpaid_sales_suggests_the_items(): void
    {
        $service = app(AssistantQuickAnswerService::class);
        $result = fn (string $message): array => ['status' => 'clarification', 'message' => $message, 'visit_context' => []];

        $this->assertContains('Which items are unpaid?', $service->nextQuestions('the stuff they took home', $result('Which unpaid sales do you mean?')));
        $this->assertNotContains('Which items are unpaid?', $service->nextQuestions('the stuff', $result('What would you like to know?')));
    }

    public function test_two_periods_without_sales_say_there_is_nothing_to_compare(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 15:00:00', 'Asia/Manila'));

        $this->assertStringContainsString('nothing to compare yet', $this->ask('Low sales this week')['message']);
    }

    public function test_polite_phrasing_is_the_same_question(): void
    {
        $this->sale('2026-12-08 09:00', [[$this->product('Synthetic Denim Jacket', 100, 20), 2]]);

        $this->assertSame($this->ask('Sales last week')['message'], $this->ask('Can I ask about the sales last week?')['message']);
    }

    #[DataProvider('receiptRequestProvider')]
    public function test_a_receipt_request_gives_the_steps_and_the_receipts_page(string $question): void
    {
        $answer = $this->ask($question);

        $this->assertStringContainsString('**Print** or **Download**', $answer['message']);
        $this->assertSame(route('receipts.index', absolute: false), $answer['link']['url']);
        $this->get($answer['link']['url'])->assertOk();
    }

    /** @return iterable<string, array{string}> */
    public static function receiptRequestProvider(): iterable
    {
        foreach (['Generate receipt for the recent transactions', 'can you make me a receipt', 'I need a receipt', 'give me the receipt for the unpaid sale', 'Print receipt'] as $question) {
            yield $question => [$question];
        }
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
            'How much should we sell this month?', 'What day of the week is it?', 'What time is it?', 'Sales this weekend', 'How many times did we sell today?', 'Sales over 500 pesos', 'Best time to post on TikTok', 'Less than 5 left', 'What should I post on weekends?', 'Sales PDF for this month', 'What is the weather today?',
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

    /** Two sales with a balance (₱600.00 in all), one settled and one paid from the start. */
    private function unpaidSales(): void
    {
        $backpack = $this->product('Synthetic Backpack', 100, 9);
        $scarf = $this->product('Synthetic Scarf', 100, 9);
        $this->sale('2026-12-10 09:00', [[$backpack, 2], [$scarf, 1]], 'partially_paid');
        $this->balance(350, 'pending');
        $this->sale('2026-12-11 09:00', [[$backpack, 1]], 'unpaid');
        $this->balance(250, 'pending');
        $this->sale('2026-12-12 09:00', [[$this->product('Synthetic Settled Cap', 100, 9), 1]]);
        $this->balance(0, 'settled');
        $this->sale('2026-12-13 09:00', [[$this->product('Synthetic Paid Top', 100, 9), 1]]);
    }

    private function balance(float $balance, string $status): void
    {
        $sale = DB::table('tbl_sales_transactions')->orderByDesc('id')->first();
        DB::table('tbl_sales_transactions')->where('id', $sale->id)->update(['customer_name' => 'Fictional Buyer']);
        DB::table('tbl_unpaid_payments')->insert(['transaction_id' => $sale->id, 'amount_paid' => max(0, $sale->total_amount - $balance), 'balance' => $balance, 'status' => $status, 'updated_by' => $this->owner->id]);
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $role.'-quick@example.test', 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role, 'profile_image' => '', 'status' => 'active',
        ]);
    }
}
