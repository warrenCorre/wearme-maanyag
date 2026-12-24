<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Assistant\AssistantAgenticTurnService;
use App\Services\Assistant\AssistantChatFileMaker;
use App\Services\Assistant\AssistantFigureCheck;
use App\Services\Assistant\AssistantQuickIntentParser;
use App\Services\Assistant\AssistantSafeChatService;
use App\Services\Assistant\AssistantSavedChatService;
use App\Services\Assistant\AssistantStoreChatService;
use App\Services\Assistant\AssistantStoreChatTools;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A normal conversation with Maanyag: the whole chat is remembered, and customers stay private.
 */
class AssistantStoreChatTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'Asia/Manila'));
        Http::preventStrayRequests();
        config([
            'assistant.quick_answers' => true,
            'assistant.mode' => 'agentic',
            'assistant.share_product_details' => true,
            'assistant.send_store_results_to_gemini' => true,
            'assistant.store_sharing_reviewed' => true,
            'services.gemini.api_key' => 'synthetic-key',
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
        ]);
        $this->owner = User::query()->create([
            'name' => 'Synthetic owner', 'email' => 'owner-chat@example.test', 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner', 'profile_image' => '', 'status' => 'active',
        ]);
        $this->category = Category::query()->create(['category_name' => 'Synthetic Bags', 'status' => 'active']);
        $this->actingAs($this->owner);
    }

    public function test_a_follow_up_sends_the_whole_chat_with_maanyags_own_answers(): void
    {
        $this->unpaidSale();
        $this->gemini([$this->says('Those are the **Synthetic Backpack** pieces.')]);

        $this->postJson(route('assistant.ask'), ['question' => 'Unpaid'])->assertOk();
        Http::assertNothingSent();
        $conversation = AssistantConversation::query()->sole();
        $this->postJson(route('assistant.ask'), ['question' => 'which items are those?', 'conversation' => $conversation->id])
            ->assertOk()->assertJsonPath('result.message', 'Those are the **Synthetic Backpack** pieces.');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $input = $request['input'];

            return array_column($input, 'type') === ['user_input', 'model_output', 'user_input']
                && $input[0]['content'][0]['text'] === 'Unpaid'
                && str_contains($input[1]['content'][0]['text'], '₱350.00')
                && $input[2]['content'][0]['text'] === 'which items are those?';
        });
    }

    public function test_only_a_chat_without_earlier_messages_tells_gemini_that_nothing_was_said_before(): void
    {
        $this->gemini([$this->says('I do not see an earlier message in this chat.'), $this->says('You asked what you asked before.')]);

        $this->postJson(route('assistant.ask'), ['question' => 'what did I ask you just before this?'])->assertOk();
        $conversation = AssistantConversation::query()->sole();
        $this->postJson(route('assistant.ask'), ['question' => 'and what did I ask you now?', 'conversation' => $conversation->id])->assertOk();

        $sent = Http::recorded()->map(fn (array $pair): string => $pair[0]['system_instruction']);
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('NOTHING EARLIER.', $sent[0]);
        $this->assertStringNotContainsString('NOTHING EARLIER.', $sent[1]);
    }

    public function test_one_question_can_use_several_lookups(): void
    {
        $this->product('Synthetic Tote', 280, 4);
        $this->gemini([
            [$this->looksUp('get_unpaid', [], 'a'), $this->looksUp('find_products', ['words' => ['tote']], 'b')],
            $this->says('You have **4** Synthetic Tote pieces at **₱280.00** and nothing unpaid.'),
        ]);

        $answer = $this->ask('tell me about the tote and then my unpaid');

        $this->assertSame('answered', $answer['status']);
        $this->assertSame('store_overview', $answer['sources'][0]['type']);
        $second = Http::recorded()[1][0];
        // A lookup without options goes back as {}, because Gemini refuses [].
        $this->assertStringContainsString('"arguments":{}', $second->body());
        $results = array_values(array_filter($second['input'], fn (array $step): bool => $step['type'] === 'function_result'));
        $this->assertSame(['a', 'b'], array_column($results, 'call_id'));
        $this->assertSame(280, json_decode($results[1]['result'][0]['text'], true)['products'][0]['price']);
    }

    public function test_customer_details_never_reach_gemini(): void
    {
        $this->unpaidSale();
        $calls = [
            $this->looksUp('get_unpaid', [], '1'), $this->looksUp('get_store_overview', [], '2'), $this->looksUp('get_sales', ['period' => 'this_month'], '3'),
            $this->looksUp('get_sales_patterns', ['period' => 'this_month'], '4'), $this->looksUp('rank_products', ['by' => 'amount'], '5'), $this->looksUp('find_products', [], '6'),
        ];
        $more = [$this->looksUp('get_slow_products', [], '7'), $this->looksUp('get_product_sales', ['words' => ['backpack'], 'period' => 'this_month'], '8')];
        $this->gemini([$calls, $more, $this->says('All good.')]);

        $this->ask('what can you tell me about Fictional Buyer, 09171234567 and my whole store?', [['role' => 'owner', 'text' => 'Did Fictional Buyer pay?'], ['role' => 'maanyag', 'text' => 'I keep that private.']]);

        $this->assertCount(3, Http::recorded());

        foreach (Http::recorded() as [$request]) {
            foreach (['Fictional', '09171234567', '9171234567', 'Hidden Street', 'SYN-SALE'] as $private) {
                $this->assertStringNotContainsString($private, $request->body());
            }
        }
    }

    public function test_turns_with_private_details_are_left_out_of_the_memory(): void
    {
        $conversation = AssistantConversation::query()->create(['user_id' => $this->owner->id, 'title' => 'Synthetic chat', 'last_message_at' => now()]);
        $said = [
            ['owner', 'How are sales?'], ['maanyag', 'Sales are fine.'],
            ['owner', 'Show the latest unpaid sale'], ['maanyag', AssistantSavedChatService::PRIVATE_DETAIL_PLACEHOLDER],
            ['owner', AssistantSavedChatService::HIDDEN_QUESTION_PLACEHOLDER], ['maanyag', 'Please keep passwords to yourself.'],
            ['owner', 'And stock?'], ['maanyag', 'Stock is fine.'],
        ];

        foreach ($said as [$role, $body]) {
            $conversation->messages()->create(['role' => $role, 'body' => $body]);
        }

        $this->assertSame(
            ['How are sales?', 'Sales are fine.', 'And stock?', 'Stock is fine.'],
            array_column(app(AssistantSavedChatService::class)->transcriptFor($conversation), 'text'),
        );
    }

    public function test_a_made_up_figure_is_rewritten_and_otherwise_withheld(): void
    {
        $this->gemini([$this->says('You sold **₱98,765.00**.'), $this->says('There are no sales yet.')]);
        $this->assertSame('There are no sales yet.', $this->ask('so, is my shop alive?')['message']);

        $this->gemini([$this->says('You sold **₱98,765.00**.'), $this->says('It was **₱98,765.00**.')]);
        $answer = $this->ask('so, is my shop alive?');
        $this->assertSame(['unavailable', AssistantSafeChatService::TEMPORARY_UNAVAILABLE_MESSAGE], [$answer['status'], $answer['message']]);
    }

    public function test_a_question_the_app_understands_is_still_answered_when_gemini_is_down(): void
    {
        $this->unpaidSale();
        Http::fake(['*' => Http::response([], 400)]);

        $answer = $this->ask('how much is unpaid?', [['role' => 'owner', 'text' => 'hello there'], ['role' => 'maanyag', 'text' => 'Hi!']]);

        $this->assertSame('answered', $answer['status']);
        $this->assertStringContainsString('₱350.00', $answer['message']);
    }

    public function test_a_full_minute_at_gemini_is_waited_out_once(): void
    {
        Sleep::fake();
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['details' => [['retryDelay' => '6s']]]], 429)
            ->push(['status' => 'completed', 'steps' => $this->says('Hello again.')])]);

        $this->assertSame('Hello again.', $this->ask('so, is my shop alive?')['message']);
        Sleep::assertSlept(fn (CarbonInterval $wait): bool => (int) $wait->totalSeconds === 7);
    }

    public function test_the_second_model_takes_over_for_the_rest_of_a_turn(): void
    {
        config(['services.gemini.model' => 'main-model', 'services.gemini.fallback_model' => 'second-model']);
        Http::fake(['*' => Http::sequence()
            ->push([], 503)
            ->push(['status' => 'requires_action', 'steps' => [$this->looksUp('get_unpaid', [], 'a')]])
            ->push(['status' => 'completed', 'steps' => $this->says('Nothing is unpaid.')])]);

        $this->assertSame('Nothing is unpaid.', $this->ask('so, is my shop alive?')['message']);
        $this->assertSame(['main-model', 'second-model', 'second-model'], Http::recorded()->map(fn (array $pair): string => $pair[0]['model'])->all());

        // The next reply does not wait for the slow model again, until ten minutes have passed.
        $this->gemini([$this->says('Hi again.'), $this->says('Hi once more.')]);
        $this->ask('so, how are you?');
        $this->travel(11)->minutes();
        $this->ask('so, how are you?');
        $this->assertSame(['second-model', 'main-model'], Http::recorded()->map(fn (array $pair): string => $pair[0]['model'])->all());
    }

    public function test_the_models_take_turns_while_google_is_overloaded(): void
    {
        Sleep::fake();
        config(['services.gemini.model' => 'main-model', 'services.gemini.fallback_model' => 'second-model']);
        Http::fake(['*' => Http::sequence()->push([], 503)->push([], 503)->push([], 503)->push(['status' => 'completed', 'steps' => $this->says('Here now.')])]);

        $this->assertSame('Here now.', $this->ask('so, is my shop alive?')['message']);
        $this->assertSame(['main-model', 'second-model', 'main-model', 'second-model'], Http::recorded()->map(fn (array $pair): string => $pair[0]['model'])->all());
    }

    public function test_an_instant_refusal_from_both_models_is_waited_out(): void
    {
        Sleep::fake();
        config(['services.gemini.model' => 'main-model', 'services.gemini.fallback_model' => 'second-model']);
        $sequence = Http::sequence();
        collect(range(1, 6))->each(fn () => $sequence->push([], 503));
        Http::fake(['*' => $sequence->push(['status' => 'completed', 'steps' => $this->says('Back again.')])]);

        $this->assertSame('Back again.', $this->ask('so, is my shop alive?')['message']);
        Sleep::assertSleptTimes(3);
    }

    public function test_the_replayed_chats_report_what_went_wrong(): void
    {
        Sleep::fake();
        Http::fake(['*' => Http::response(['status' => 'completed', 'steps' => $this->says('Okay.')])]);

        $this->artisan('assistant:chats', ['--only' => 'reports'])->expectsOutputToContain('wrong or missing file')->assertFailed();
        $this->artisan('assistant:chats', ['--only' => 'no such chat'])->assertFailed();
        $this->assertSame(0, AssistantConversation::query()->count());
    }

    public function test_a_reminder_for_one_buyer_does_not_carry_everyones_total(): void
    {
        $this->unpaidSale();
        $this->gemini([[$this->looksUp('get_unpaid', [], 'a')], $this->says("₱350.00 is unpaid. You can send:\nHi [name]! Your balance of **₱350.00** is still open.")]);

        $this->assertSame("₱350.00 is unpaid. You can send:\nHi [name]! Your balance of [balance] is still open.", $this->ask('so, what do I text them?')['message']);
    }

    public function test_the_chat_is_off_unless_the_owner_allowed_product_details(): void
    {
        config(['assistant.share_product_details' => false]);
        $this->unpaidSale();
        Http::fake();

        $this->assertStringContainsString('₱350.00', $this->ask('how much is unpaid?', [['role' => 'owner', 'text' => 'hello'], ['role' => 'maanyag', 'text' => 'Hi!']])['message']);
        Http::assertNothingSent();
    }

    #[DataProvider('spokenLanguages')]
    public function test_gemini_is_told_the_language_of_the_latest_message(string $question, string $language): void
    {
        $this->gemini([$this->says('Okay.')]);
        $this->ask($question);

        Http::assertSent(fn (Request $request): bool => str_contains($request['system_instruction'], 'The latest message is in '.$language));
    }

    /** @return array<string, array{string, string}> */
    public static function spokenLanguages(): array
    {
        return [
            'Bisaya request' => ['himoi kog caption ana', 'Bisaya'],
            'Bisaya change' => ['mas mubo', 'Bisaya'],
            'Taglish request' => ['gawan mo ng caption yun', 'Taglish'],
            'English request' => ['write me something nice to post', 'English'],
        ];
    }

    public function test_a_report_can_be_asked_for_and_its_button_stays_in_the_saved_chat(): void
    {
        $this->gemini([[$this->looksUp('make_file', ['report' => 'sales', 'format' => 'excel', 'period' => 'last_month'], 'a')], $this->says('Your sales report for last month is ready as Excel. The button below opens it.')]);

        $reply = $this->postJson(route('assistant.ask'), ['question' => 'now make that for last month in excel'])->assertOk()
            ->assertJsonPath('result.download_name', 'Sales report, November 2026')
            ->assertJsonPath('result.download_type', 'Excel')
            ->assertJsonPath('result.sources.0.type', 'sales');
        $url = $reply->json('result.download');

        $this->assertSame('/reports/sales/export?format=excel&period=monthly&date=2026-11-01', $url);
        $this->get($url)->assertOk()->assertDownload('sales-report-monthly-2026-11-01.xlsx');
        $this->assertStringNotContainsString('/reports/', Http::recorded()[1][0]->body());
        $this->get(route('assistant.chats.show', $reply->json('conversation.id')))->assertOk()->assertSee(e($url), false)->assertSee('Sales report, November 2026')->assertSee('download aria-label', false);
    }

    #[DataProvider('files')]
    public function test_each_report_opens(array $arguments, string $path): void
    {
        $made = app(AssistantChatFileMaker::class)->make($arguments, CarbonImmutable::now('Asia/Manila'));

        $this->assertStringStartsWith($path, $made['file']['url']);
        $this->get($made['file']['url'])->assertOk();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function files(): array
    {
        return [
            'one day' => [['report' => 'sales', 'format' => 'pdf', 'period' => 'day:2026-12-10'], '/reports/sales/export?format=pdf&period=daily&date=2026-12-10'],
            'last week' => [['report' => 'sales', 'format' => 'pdf', 'period' => 'last_week'], '/reports/sales/export?format=pdf&period=weekly&date=2026-12-07'],
            'named month' => [['report' => 'sales', 'format' => 'pdf', 'period' => 'month:2026-10'], '/reports/sales/export?format=pdf&period=monthly&date=2026-10-01'],
            'this year' => [['report' => 'sales', 'format' => 'excel', 'period' => 'this_year'], '/reports/sales/export?format=excel&period=yearly&date=2026-01-01'],
            'stock' => [['report' => 'stock', 'format' => 'excel'], '/reports/inventory/export?format=excel'],
            'sales in Word' => [['report' => 'sales', 'format' => 'word', 'period' => 'last_month'], '/reports/sales/export?format=word&period=monthly&date=2026-11-01'],
            'stock with pieces sold' => [['report' => 'stock', 'format' => 'pdf', 'period' => 'last_month'], '/reports/inventory/export?format=pdf&period=monthly&date=2026-11-01'],
            'overview' => [['report' => 'overview', 'format' => 'pdf'], '/assistant/store-overview.pdf?'],
            'chosen sections' => [['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock', 'products_sold']], '/assistant/custom-report?'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_a_file_that_does_not_exist_is_explained_instead(array $arguments): void
    {
        $made = app(AssistantChatFileMaker::class)->make($arguments, CarbonImmutable::now('Asia/Manila'));

        $this->assertNull($made['file']);
        $this->assertArrayHasKey('error', $made['facts']);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refusedFiles(): array
    {
        return [
            'an unknown format' => [['report' => 'sales', 'format' => 'csv', 'period' => 'today']],
            'no period' => [['report' => 'sales', 'format' => 'pdf']],
            'future month' => [['report' => 'sales', 'format' => 'pdf', 'period' => 'month:2027-01']],
            'rolling days' => [['report' => 'sales', 'format' => 'pdf', 'period' => 'last_30_days']],
            'customers' => [['report' => 'customers', 'format' => 'pdf']],
            'unknown section' => [['report' => 'custom', 'format' => 'pdf', 'sections' => ['customers']]],
            'overview in Excel' => [['report' => 'overview', 'format' => 'excel']],
            'overview in Word' => [['report' => 'overview', 'format' => 'word']],
        ];
    }

    public function test_a_finished_file_is_still_given_when_the_reply_breaks_off(): void
    {
        $this->gemini([[$this->looksUp('make_file', ['report' => 'stock', 'format' => 'excel'], 'a')]]);
        $answer = $this->ask('can I have the stocks in excel?');

        $this->assertSame(['answered', 'The file is ready. Download it below.', 'Stock report, Dec 14, 2026'], [$answer['status'], $answer['message'], $answer['download_name']]);
    }

    public function test_a_custom_report_shows_its_card_and_no_made_up_link(): void
    {
        $this->gemini([
            [$this->looksUp('make_file', ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock']], 'a')],
            $this->says("Your low stock report is below, for [name].\n\n[Low stock](file_url)"),
        ]);
        $reply = $this->postJson(route('assistant.ask'), ['question' => 'low stock report please'])->assertOk()
            ->assertJsonPath('result.message', 'Your low stock report is below, for [name].')
            ->assertJsonPath('result.download_name', 'Low stock, Dec 14, 2026');

        $this->assertStringStartsWith('/assistant/custom-report?', $reply->json('result.download'));
        $this->get(route('assistant.chats.show', $reply->json('conversation.id')))->assertOk()
            ->assertSee("startsWith('/assistant/custom-report?')", false)
            ->assertSee(e($reply->json('result.download')), false)->assertSee('download aria-label', false);
    }

    public function test_notes_are_written_after_the_figures_and_corrected_once(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $options = ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => true];
        $wrong = ['Synthetic Tote has 77 pieces left, so restock it.', 'Set its alert higher than 2.'];
        $right = ['Synthetic Tote has 1 piece left, so restock it.', 'Set its alert higher than 2.'];

        $this->gemini([
            [$this->looksUp('make_file', $options, 'a')],
            [$this->looksUp('make_file', [...$options, 'notes' => $wrong], 'b')],
            [$this->looksUp('make_file', [...$options, 'notes' => $right], 'c')],
            $this->says('Your low stock report with my notes is below.'),
        ]);
        $answer = $this->ask('low stock report with your advice in the file');

        $this->assertSame('Your low stock report with my notes is below.', $answer['message']);
        $this->assertStringContainsString('notes=', $answer['download']);
        $this->assertStringContainsString('Not yet. Call make_file again', Http::recorded()[1][0]->body());
        $this->assertStringContainsString('77', Http::recorded()[2][0]->body());
    }

    public function test_a_first_change_is_not_lost_when_the_notes_follow(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $file = app(AssistantChatFileMaker::class)->make(['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock', 'unpaid']], CarbonImmutable::now('Asia/Manila'))['file'];
        $this->gemini([
            [$this->looksUp('change_last_file', ['remove_sections' => ['unpaid'], 'with_notes' => true], 'a')],
            [$this->looksUp('change_last_file', ['notes' => ['Synthetic Tote has 1 piece left, so restock it.', 'Show Synthetic Tote first in your posts.']], 'b')],
            $this->says('It is below with my advice.'),
        ]);

        $options = app(AssistantAgenticTurnService::class)->answer('take out the unpaid part and add your advice', null, ['transcript' => [['role' => 'owner', 'text' => 'low stock pdf']], 'last_file' => [...$file, 'is_latest' => true]])['download_options'];

        $this->assertSame(['low_stock'], $options['sections']);
        $this->assertCount(2, $options['notes']);
    }

    public function test_short_bisaya_changes_are_answered_in_bisaya(): void
    {
        foreach (['apila ang best sellers', 'himoa og excel', 'butangi og low stock', 'tangtanga ang unpaid'] as $message) {
            $this->assertSame('ceb', app(AssistantQuickIntentParser::class)->language($message));
        }
    }

    #[DataProvider('formatChanges')]
    public function test_another_format_needs_no_gemini(string $message, ?string $type): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $file = app(AssistantChatFileMaker::class)->make(['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock']], CarbonImmutable::now('Asia/Manila'))['file'];
        $this->gemini([$this->says('Sure.')]);

        $answer = app(AssistantAgenticTurnService::class)->answer($message, null, ['transcript' => [['role' => 'owner', 'text' => 'low stock pdf']], 'last_file' => [...$file, 'is_latest' => true]]);

        $this->assertSame($type, $answer['download_type'] ?? null);
        Http::assertSentCount($type === null ? 1 : 0);
    }

    /** @return array<string, array{string, string|null}> */
    public static function formatChanges(): array
    {
        return [
            'English' => ['make it Excel', 'Excel'],
            'polite' => ['Can you make it in Excel instead, please?', 'Excel'],
            'Bisaya' => ['himoa og excel', 'Excel'],
            'Taglish' => ['gawin mong Excel', 'Excel'],
            'Word' => ['make it Word', 'Word'],
            'a Word document' => ['can you make that a Word document please', 'Word'],
            'DOCX' => ['docx instead', 'Word'],
            'Word in Bisaya' => ['himoa og word', 'Word'],
            'Word in Taglish' => ['gawin mong Word file', 'Word'],
            'a word in a caption' => ['change the word', null],
            'with more in it' => ['make it Excel and add best sellers', null],
            'the same format' => ['make it a PDF', null],
        ];
    }

    #[DataProvider('messagesAfterAFile')]
    public function test_only_a_change_of_the_file_skips_the_app_steps(string $message, bool $isLatest, bool $isChange): void
    {
        $this->assertSame($isChange, app(AssistantStoreChatService::class)->changesLastFile($message, ['last_file' => ['is_latest' => $isLatest]]));
    }

    /** @return array<string, array{string, bool, bool}> */
    public static function messagesAfterAFile(): array
    {
        return [
            'another part' => ['add low stock too', true, true],
            'another part in Bisaya' => ['apila ang low stock', true, true],
            'a part less in Taglish' => ['tanggalin mo yung unpaid', true, true],
            'long after the file' => ['add low stock too', false, false],
            'pieces of stock' => ['add 5 stock to the tote', true, false],
            'how to do it' => ['how do I add stock?', true, false],
            'something else' => ['what sells best?', true, false],
        ];
    }

    public function test_the_last_file_of_a_chat_can_be_changed_by_chatting(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $this->gemini([
            [$this->looksUp('make_file', ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => false], 'a')],
            $this->says('Your low stock report is below.'),
            [$this->looksUp('change_last_file', ['format' => 'excel', 'add_sections' => ['products_sold']], 'b')],
            $this->says('It is below in Excel, with best sellers.'),
        ]);

        $this->postJson(route('assistant.ask'), ['question' => 'make a low stock report please'])->assertOk()->assertJsonMissingPath('result.download_options');
        $chat = AssistantConversation::query()->sole();
        $this->postJson(route('assistant.ask'), ['question' => 'put it in excel and add best sellers', 'conversation' => $chat->id])
            ->assertOk()->assertJsonPath('result.download_type', 'Excel')->assertJsonPath('result.download_name', 'Low stock and best sellers, Dec 1 to 14, 2026');

        $this->assertStringNotContainsString('change_last_file', json_encode(Http::recorded()[0][0]['tools']));
        $this->assertStringContainsString('Low stock, Dec 14, 2026', json_encode(Http::recorded()[2][0]['tools']));
        $this->assertSame(['low_stock', 'products_sold'], app(AssistantSavedChatService::class)->lastFileFor($chat)['options']['sections']);
    }

    #[DataProvider('adviceRequests')]
    public function test_the_owners_words_decide_whether_a_file_gets_advice(string $question, bool $isAsked): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $options = ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => false];
        $notes = ['Synthetic Tote has 1 piece left, so restock it.', 'Show Synthetic Tote first in your posts.'];

        $this->gemini([
            [$this->looksUp('make_file', $options, 'a')],
            ...($isAsked ? [[$this->looksUp('make_file', [...$options, 'notes' => $notes], 'b')]] : []),
            $this->says('Your low stock report is below.'),
        ]);

        $this->assertSame($isAsked, str_contains($this->ask($question)['download'], 'notes='));
    }

    /** @return array<string, array{string, bool}> */
    public static function adviceRequests(): array
    {
        return [
            'English' => ['low stock report in PDF with your advice inside', true],
            'Bisaya' => ['himoi ko og PDF sa low stock, apil imong mga tambag', true],
            'Taglish' => ['gawan mo ako ng PDF ng low stock na may payo mo', true],
            'plain' => ['low stock report in PDF', false],
            'refused' => ['low stock report in PDF without your advice', false],
        ];
    }

    public function test_late_notes_are_asked_for_once_more_by_themselves(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $options = ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => true];
        $wrong = [...$options, 'notes' => ['Synthetic Tote has 77 pieces left.', 'Restock it.']];

        $this->gemini([
            [$this->looksUp('make_file', $options, 'a')], [$this->looksUp('make_file', $wrong, 'b')], [$this->looksUp('make_file', $wrong, 'c')],
            $this->says("Synthetic Tote has 1 piece left, so restock it.\n- Show Synthetic Tote first in your posts."),
        ]);
        $answer = $this->ask('low stock report with your advice in the file');

        $this->assertSame('The file is ready, with my advice inside. Download it below.', $answer['message']);
        $this->assertStringContainsString('notes=', $answer['download']);
    }

    public function test_a_file_never_claims_notes_that_were_not_written(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $options = ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => true];

        $this->gemini([
            [$this->looksUp('make_file', $options, 'a')],
            $this->says('Your report with my advice is below.'),
            $this->says('Your report with my advice is below.'),
        ]);
        $answer = $this->ask('low stock report with your advice in the file');

        $this->assertStringContainsString('I left my written advice out', $answer['message']);
        $this->assertStringNotContainsString('notes=', $answer['download']);
    }

    public function test_the_file_is_still_given_when_its_notes_never_pass(): void
    {
        $this->product('Synthetic Tote', 280, 1);
        $options = ['report' => 'custom', 'format' => 'pdf', 'sections' => ['low_stock'], 'compare_with' => 'none', 'with_notes' => true];
        $wrong = [...$options, 'notes' => ['Synthetic Tote has 77 pieces left.', 'Restock it.']];

        $this->gemini([
            [$this->looksUp('make_file', $options, 'a')], [$this->looksUp('make_file', $wrong, 'b')], [$this->looksUp('make_file', $wrong, 'c')],
        ]);
        $answer = $this->ask('low stock report with your advice in the file');

        $this->assertStringContainsString('I left my written advice out', $answer['message']);
        $this->assertStringStartsWith('/assistant/custom-report?', $answer['download']);
        $this->assertStringNotContainsString('notes=', $answer['download']);
    }

    public function test_the_chat_and_sign_in_pages_ask_the_phone_to_make_room_for_its_keyboard(): void
    {
        $this->get(route('assistant.index'))->assertOk()
            ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1.0, interactive-widget=resizes-content">', false);
        $this->get(route('categories.index'))->assertOk()
            ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1.0">', false);

        auth()->logout();
        $this->get(route('login'))->assertOk()
            ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1.0, interactive-widget=resizes-content">', false);
    }

    public function test_a_file_is_never_promised_without_one(): void
    {
        $promise = $this->says('Your sales PDF is ready! Just open it.');
        $this->gemini([$promise, [$this->looksUp('make_file', ['report' => 'sales', 'format' => 'pdf', 'period' => 'this_month'], 'a')], $promise]);
        $this->assertStringContainsString('period=monthly&date=2026-12-01', $this->ask('so can I have that on paper?')['download']);

        $this->gemini([$promise, $promise]);
        $answer = $this->ask('so can I have that on paper?');
        $this->assertSame('unavailable', $answer['status']);
        $this->assertArrayNotHasKey('download', $answer);
    }

    #[DataProvider('filesWithoutTopic')]
    public function test_a_file_without_a_topic_is_asked_about_and_not_guessed(string $question, string $format, string $words): void
    {
        $this->gemini([]);
        $answer = $this->ask($question);

        Http::assertNothingSent();
        $this->assertSame('general_chat', $answer['status']);
        $this->assertArrayNotHasKey('download', $answer);
        $this->assertStringContainsString($words, $answer['message']);
        $this->assertCount(4, $answer['suggestions']);
        $this->assertStringStartsWith($format.' ', $answer['suggestions'][0]);
        $this->assertSame(! str_contains($question, 'month') && ! str_contains($question, 'bulana'), preg_match('/month|bulana|buwan/', $answer['suggestions'][0]) === 1);
    }

    /** @return array<string, array{string, string, string}> */
    public static function filesWithoutTopic(): array
    {
        return [
            'the words the Owner used' => ['generate me a pdf', 'PDF', 'Which report do you want in the PDF?'],
            'a report' => ['Can you make me a report please?', 'PDF', 'Which report'],
            'Excel' => ['I need an excel file', 'Excel', 'in the Excel?'],
            'only a period' => ['make a report for last month', 'PDF', 'Which report'],
            'Bisaya with a period' => ['himoi ko og report karong bulana', 'PDF', 'Unsa nga report'],
            'Bisaya' => ['himoi ko og pdf beh', 'PDF', 'Unsa nga report'],
            'Taglish' => ['gawan mo ako ng report', 'PDF', 'Anong report'],
        ];
    }

    public function test_the_answer_to_which_report_goes_to_the_chat_with_the_question(): void
    {
        $this->gemini([[$this->looksUp('make_file', ['report' => 'stock', 'format' => 'pdf'], 'a')], $this->says('Your stock report is below, ready to download.')]);
        $this->postJson(route('assistant.ask'), ['question' => 'generate me a pdf'])->assertOk();
        $this->postJson(route('assistant.ask'), ['question' => 'PDF of my stock', 'conversation' => AssistantConversation::query()->sole()->id])
            ->assertOk()->assertJsonPath('result.download_type', 'PDF');

        $this->assertStringContainsString('Which report do you want', Http::recorded()[0][0]->body());
    }

    public function test_the_choices_also_come_with_geminis_own_question(): void
    {
        $this->gemini([$this->says('Which report would you like as a PDF?')]);
        $this->postJson(route('assistant.ask'), ['question' => 'What sells best?'])->assertOk();
        $this->postJson(route('assistant.ask'), ['question' => 'generate me a pdf', 'conversation' => AssistantConversation::query()->sole()->id])
            ->assertOk()->assertJsonPath('result.message', 'Which report would you like as a PDF?')->assertJsonCount(4, 'result.suggestions')->assertJsonMissingPath('result.download');
    }

    public function test_a_caption_does_not_name_the_report(): void
    {
        $this->gemini([$this->says('Grab our best tote today!')]);
        $this->postJson(route('assistant.ask'), ['question' => 'Write a short caption for my best seller'])->assertOk();
        $this->postJson(route('assistant.ask'), ['question' => 'generate me a pdf', 'conversation' => AssistantConversation::query()->sole()->id])
            ->assertOk()->assertJsonCount(4, 'result.suggestions')->assertJsonMissingPath('result.download');
        Http::assertSentCount(1);
    }

    public function test_a_file_still_follows_the_topic_of_the_chat(): void
    {
        $this->gemini([[$this->looksUp('make_file', ['report' => 'custom', 'format' => 'pdf', 'sections' => ['products_sold'], 'period' => 'this_month'], 'a')], $this->says('Your best sellers are below, ready to download.')]);
        $this->postJson(route('assistant.ask'), ['question' => 'What sells best?'])->assertOk();
        $this->postJson(route('assistant.ask'), ['question' => 'generate me a pdf', 'conversation' => AssistantConversation::query()->sole()->id])
            ->assertOk()->assertJsonPath('result.download_type', 'PDF');
    }

    #[DataProvider('refusedLookups')]
    public function test_a_lookup_refuses_what_it_cannot_read(string $name, array $arguments): void
    {
        $this->assertArrayHasKey('error', app(AssistantStoreChatTools::class)->execute($name, $arguments, CarbonImmutable::now('Asia/Manila')));
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function refusedLookups(): array
    {
        return [
            'unknown lookup' => ['get_customers', []],
            'missing period' => ['get_sales', []],
            'future day' => ['get_sales', ['period' => 'day:2026-12-25']],
            'impossible day' => ['get_sales', ['period' => 'day:2026-02-31']],
            'unknown ranking' => ['rank_products', ['by' => 'profit']],
            'no product words' => ['get_product_sales', ['words' => [], 'period' => 'today']],
        ];
    }

    #[DataProvider('figures')]
    public function test_figures_are_checked_against_the_records(string $reply, array $unsupported): void
    {
        $facts = [['total' => 7280.5, 'earlier' => 3970, 'price' => 280, 'stock' => 4]];

        $this->assertSame($unsupported, app(AssistantFigureCheck::class)->unsupported($reply, $facts, ['how about 2026?']));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function figures(): array
    {
        return [
            'recorded figures' => ['**₱7,280.50**, with 4 left at ₱280.00.', []],
            'price times pieces' => ['All 4 would bring in ₱1,120.00.', []],
            'a discount idea and a time' => ['Try 20% off and post at 7 PM. Here are 3 ideas.', []],
            'a numbered list' => ["1. Post it\n2. Bundle it", []],
            'made-up money' => ['You made ₱51,234.00.', ['₱51,234.00']],
            'made-up stock' => ['You have 9 pieces left.', ['9']],
            'a wrong number in Bisaya words' => ['Naa pa mi baynte-kuwatro (4 pieces) nabilin.', ['baynte-kuwatro']],
            'a wrong number in English words' => ['Only twenty-four left!', ['twenty-four']],
            'everyday words with the same letters' => ['Mao ni ang mas mubo nga caption, bayente ka na!', []],
        ];
    }

    /**
     * @param  list<array{role: string, text: string}>  $transcript
     * @return array<string, mixed>
     */
    private function ask(string $question, array $transcript = []): array
    {
        return app(AssistantAgenticTurnService::class)->answer($question, null, ['transcript' => $transcript]);
    }

    /** @param list<list<array<string, mixed>>> $replies */
    private function gemini(array $replies): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        $sequence = Http::sequence()->whenEmpty(Http::response([], 400));

        foreach ($replies as $steps) {
            $sequence->push(['status' => collect($steps)->contains('type', 'function_call') ? 'requires_action' : 'completed', 'steps' => $steps]);
        }

        Http::fake(['*' => $sequence]);
    }

    /** @return list<array<string, mixed>> */
    private function says(string $text): array
    {
        return [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $text]]]];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function looksUp(string $name, array $arguments, string $id): array
    {
        return ['type' => 'function_call', 'name' => $name, 'arguments' => $arguments === [] ? (object) [] : $arguments, 'id' => $id];
    }

    private function product(string $name, float $price, int $quantity): Product
    {
        return Product::query()->create([
            'product_code' => 'SYN-'.++$this->sequence, 'product_name' => $name, 'category_id' => $this->category->id, 'description' => '',
            'collection_date' => '2026-01-05', 'price' => $price, 'quantity' => $quantity, 'low_stock_threshold' => 2, 'image' => '',
            'status' => 'active', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]);
    }

    private function unpaidSale(): void
    {
        $backpack = $this->product('Synthetic Backpack', 450, 9);
        $sale = DB::table('tbl_sales_transactions')->insertGetId([
            'transaction_no' => 'SYN-SALE-1', 'sale_type' => 'walk_in', 'online_platform' => '', 'customer_name' => 'Fictional Buyer', 'customer_contact' => '09171234567',
            'delivery_address' => '1 Hidden Street', 'total_amount' => 450, 'payment_status' => 'partially_paid', 'recorded_by' => $this->owner->id, 'transaction_date' => '2026-12-10 02:00:00',
        ]);
        DB::table('tbl_sales_transaction_items')->insert(['transaction_id' => $sale, 'product_id' => $backpack->id, 'quantity' => 1, 'unit_price' => 450, 'subtotal' => 450]);
        DB::table('tbl_unpaid_payments')->insert(['transaction_id' => $sale, 'amount_paid' => 100, 'balance' => 350, 'status' => 'pending', 'updated_by' => $this->owner->id]);
    }
}
