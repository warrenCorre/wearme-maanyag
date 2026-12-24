<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\Assistant\AssistantAnswerService;
use App\Services\Assistant\AssistantContextService;
use App\Services\Assistant\AssistantSavedChatService;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Tests\TestCase;

class AssistantSavedChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_question_starts_a_saved_chat_that_later_turns_continue(): void
    {
        $owner = $this->createUser('store_owner');
        $this->withoutGemini();

        $first = $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Hi!', 'conversation' => ''])
            ->assertJsonPath('result.status', 'social')
            ->assertJsonPath('conversation.title', 'New chat');

        $conversationId = $first->json('conversation.id');
        $first->assertJsonPath('conversation.url', '/assistant/chats/'.$conversationId);

        $this->postJson(route('assistant.ask'), ['question' => 'Good evening', 'conversation' => $conversationId])
            ->assertJsonPath('conversation.id', $conversationId);

        $conversation = AssistantConversation::query()->sole();
        $this->assertSame($owner->id, $conversation->user_id);
        $this->assertSame(
            [['owner', 'Hi!'], ['maanyag', 'Hi! I\'m Maanyag. Happy to chat or help with a question about your store.'], ['owner', 'Good evening']],
            $conversation->messages()->get()->take(3)->map(fn (AssistantMessage $message): array => [$message->role, $message->body])->all(),
        );
        $this->assertSame('social', $conversation->messages()->get()->last()->status);
        $this->assertSame(4, $conversation->messages()->count());
    }

    public function test_an_empty_conversation_field_starts_a_new_chat(): void
    {
        $owner = $this->createUser('store_owner');
        $this->withoutGemini();

        $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Hi!', 'conversation' => '']);
        $this->postJson(route('assistant.ask'), ['question' => 'Good evening', 'conversation' => '']);

        $this->assertSame(['Hi!', 'Good evening'], AssistantConversation::query()->orderBy('id')->get()->map(fn (AssistantConversation $chat): string => $chat->messages()->first()->body)->all());
    }

    public function test_saved_chats_are_listed_newest_first_and_can_be_reopened(): void
    {
        $owner = $this->createUser('store_owner');
        $older = AssistantConversation::factory()->for($owner, 'user')->create(['title' => 'Stock check', 'last_message_at' => now()->subDay()]);
        $newer = AssistantConversation::factory()->for($owner, 'user')->create(['title' => 'Sales this week', 'last_message_at' => now()]);
        AssistantMessage::factory()->for($older, 'conversation')->create(['body' => 'How many products are low?']);
        AssistantMessage::factory()->for($older, 'conversation')->fromMaanyag('answered')->create([
            'body' => 'Three products are low on stock.',
            'sources' => [['type' => 'low_stock', 'label' => 'Current low-stock products', 'as_of' => '2026-12-09']],
        ]);

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertOk()
            ->assertSeeInOrder(['Sales this week', 'Stock check']);

        $this->get(route('assistant.chats.show', $older))
            ->assertOk()
            ->assertSee('How many products are low?')
            ->assertSee('Three products are low on stock.')
            ->assertSee('Current low-stock products')
            ->assertSee('name="conversation" value="'.$older->id.'"', false)
            ->assertSee('data-assistant-title>Stock check</h2>', false);

        $this->assertMatchesRegularExpression(
            '/data-chat-item="'.$older->id.'"[^>]*>\s*<a class="[^"]*bg-rose-100[^"]*" href="\/assistant\/chats\/'.$older->id.'" data-chat-link\s+aria-current="page"/',
            $this->get(route('assistant.chats.show', $older))->getContent(),
        );

        $this->assertNotNull($newer);
    }

    public function test_saved_chats_are_grouped_into_today_and_recents_by_manila_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 09:00', 'Asia/Manila'));
        $owner = $this->createUser('store_owner');

        foreach (['This morning' => '2026-12-14 00:05', 'Late last night' => '2026-12-13 23:55', 'Two weeks ago' => '2026-11-30 10:00'] as $title => $manilaTime) {
            AssistantConversation::factory()->for($owner, 'user')->create([
                'title' => $title,
                'last_message_at' => Carbon::parse($manilaTime, 'Asia/Manila')->utc(),
            ]);
        }

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertOk()
            ->assertSeeInOrder(['data-chat-group="Today"', 'This morning', 'data-chat-group="Recents"', 'Late last night', 'Two weeks ago'], false)
            ->assertSee('title="Two weeks ago"', false)
            ->assertSee('class="reply-dots', false)
            ->assertSee('role="status" data-assistant-progress', false)
            ->assertDontSee('Thinking')
            ->assertDontSee('data-chat-group="Yesterday"', false)
            ->assertDontSee('data-chat-group="Previous', false);
    }

    public function test_reopening_a_chat_restores_its_screened_public_memory_for_the_next_turn(): void
    {
        config(['services.gemini.allow_conversation' => true, 'services.gemini.allow_store_data' => false]);
        $owner = $this->createUser('store_owner');
        $this->mock(AssistantContextService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('build');
        });
        $this->mock(GeminiClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('generateText')->once()
                ->withArgs(fn (string $prompt): bool => $prompt === 'Current screened general-chat turn: joke')
                ->andReturn('{"kind":"general_chat","reply":"A cheerful thought!"}');
            $mock->shouldReceive('generateText')->once()
                ->withArgs(fn (string $prompt): bool => str_contains($prompt, '"turn":"joke","reply":"A cheerful thought!"')
                    && str_ends_with($prompt, 'Current screened general-chat turn: okay'))
                ->andReturn('{"kind":"general_chat","reply":"Happy to keep chatting!"}');
        });

        $conversationId = $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Joke', 'conversation' => ''])
            ->assertJsonPath('result.status', 'general_chat')
            ->json('conversation.id');

        $this->get(route('assistant.index'))->assertOk();
        $this->assertNull(session()->cache()->get('assistant.public_chat_history'));

        $this->get(route('assistant.chats.show', $conversationId))->assertOk();
        $this->postJson(route('assistant.ask'), ['question' => 'Okay', 'conversation' => $conversationId])
            ->assertJsonPath('result.message', 'Happy to keep chatting!');
    }

    public function test_reopened_memory_stays_local_when_conversation_sharing_is_off(): void
    {
        config(['services.gemini.allow_conversation' => false]);
        $owner = $this->createUser('store_owner');
        $conversation = AssistantConversation::factory()->for($owner, 'user')->create([
            'chat_memory' => ['chat_history' => [['turn' => 'joke', 'reply' => 'A cheerful thought!']]],
        ]);

        $this->actingAs($owner)->get(route('assistant.chats.show', $conversation))->assertOk();

        $this->assertNull(session()->cache()->get('assistant.public_chat_history'));
    }

    public function test_saved_chat_keeps_a_placeholder_instead_of_latest_unpaid_sale_details(): void
    {
        $owner = $this->createUser('store_owner');
        $sale = SalesTransaction::query()->create([
            'transaction_no' => 'SYN-SAVED-001',
            'sale_type' => 'walk_in',
            'online_platform' => '',
            'customer_name' => 'Synthetic Buyer',
            'customer_contact' => '0000000001',
            'delivery_address' => 'Synthetic address',
            'total_amount' => '35.00',
            'payment_status' => 'partially_paid',
            'recorded_by' => $owner->id,
            'transaction_date' => '2026-11-07 10:00:00',
        ]);
        $sale->unpaidPayment()->create([
            'amount_paid' => '10.00', 'balance' => '25.00', 'payment_date' => null,
            'status' => 'pending', 'updated_by' => $owner->id,
        ]);
        $this->withoutGemini();

        $response = $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Show the latest unpaid sale', 'conversation' => ''])
            ->assertJsonPath('result.status', 'answered');

        $this->assertStringContainsString('Synthetic Buyer', $response->json('result.message'));
        $reply = AssistantMessage::query()->where('role', 'maanyag')->sole();
        $this->assertSame(AssistantSavedChatService::PRIVATE_DETAIL_PLACEHOLDER, $reply->body);
        $this->assertNull($reply->sources);
        $this->assertDatabaseMissing('tbl_assistant_messages', ['body' => $response->json('result.message')]);
        foreach (['Synthetic Buyer', '0000000001', 'Synthetic address', 'SYN-SAVED-001'] as $privateValue) {
            $this->assertSame(0, AssistantMessage::query()->where('body', 'like', '%'.$privateValue.'%')->count());
        }
    }

    public function test_saved_questions_use_the_privacy_screened_text(): void
    {
        $owner = $this->createUser('store_owner');
        $this->withoutGemini();

        $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Did 09171234567 pay already?', 'conversation' => '']);
        $this->postJson(route('assistant.ask'), ['question' => 'My password: fictional-secret-123', 'conversation' => '']);

        $questions = AssistantMessage::query()->where('role', 'owner')->orderBy('id')->pluck('body')->all();
        $this->assertCount(2, $questions);
        $this->assertStringNotContainsString('09171234567', $questions[0]);
        $this->assertStringContainsString('[private contact]', $questions[0]);
        $this->assertSame(AssistantSavedChatService::HIDDEN_QUESTION_PLACEHOLDER, $questions[1]);
        $this->assertSame(0, AssistantConversation::query()->where('title', 'like', '%fictional-secret%')->count());
        $this->assertSame(0, AssistantConversation::query()->where('title', 'like', '%0917%')->count());
    }

    public function test_unfinished_turns_are_not_saved_and_download_links_are_never_kept(): void
    {
        $owner = $this->createUser('store_owner');
        $this->mock(AssistantAnswerService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('answer')->once()->andReturn(['status' => 'unavailable', 'message' => 'Please try again in a moment.']);
            $mock->shouldReceive('answer')->once()->andReturn([
                'status' => 'answered',
                'message' => 'Your sales PDF is ready.',
                'download' => '/assistant/sales-report.pdf?signature=fictional',
                'sources' => [['type' => 'sales_summary', 'label' => 'Recorded sales', 'as_of' => '2026-12-10']],
            ]);
        });

        $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'Sales PDF please', 'conversation' => ''])
            ->assertJsonMissingPath('conversation');
        $this->assertDatabaseCount('tbl_assistant_conversations', 0);

        $this->postJson(route('assistant.ask'), ['question' => 'Sales PDF please', 'conversation' => ''])
            ->assertJsonPath('result.download', '/assistant/sales-report.pdf?signature=fictional');

        $reply = AssistantMessage::query()->where('role', 'maanyag')->sole();
        $this->assertEquals([['type' => 'sales_summary', 'label' => 'Recorded sales', 'as_of' => '2026-12-10']], $reply->sources);
        $this->assertSame(0, AssistantMessage::query()->where('body', 'like', '%signature%')->count());
    }

    public function test_owner_can_rename_and_delete_a_saved_chat(): void
    {
        $owner = $this->createUser('store_owner');
        $conversation = AssistantConversation::factory()->for($owner, 'user')->create(['title' => 'Old title']);
        AssistantMessage::factory()->for($conversation, 'conversation')->count(2)->create();

        $this->actingAs($owner)->patchJson(route('assistant.chats.update', $conversation), ['title' => '  Weekend sales  '])
            ->assertOk()
            ->assertJsonPath('conversation.title', 'Weekend sales');
        $this->patchJson(route('assistant.chats.update', $conversation), ['title' => '   '])
            ->assertUnprocessable();
        $this->patchJson(route('assistant.chats.update', $conversation), ['title' => str_repeat('a', 81)])
            ->assertUnprocessable();

        $this->delete(route('assistant.chats.destroy', $conversation))
            ->assertRedirect(route('assistant.index'));

        $this->assertDatabaseCount('tbl_assistant_conversations', 0);
        $this->assertDatabaseCount('tbl_assistant_messages', 0);
    }

    public function test_owners_cannot_see_or_change_each_others_chats_and_cashiers_are_refused(): void
    {
        $owner = $this->createUser('store_owner');
        $otherOwner = $this->createUser('store_owner', 'other-owner@example.test');
        $cashier = $this->createUser('cashier');
        $conversation = AssistantConversation::factory()->for($otherOwner, 'user')->create(['title' => 'Private plans']);

        $this->actingAs($owner)->get(route('assistant.index'))->assertDontSee('Private plans');
        $this->get(route('assistant.chats.show', $conversation))->assertNotFound();
        $this->patchJson(route('assistant.chats.update', $conversation), ['title' => 'Mine now'])->assertNotFound();
        $this->delete(route('assistant.chats.destroy', $conversation))->assertNotFound();
        $this->withoutGemini();
        $this->postJson(route('assistant.ask'), ['question' => 'Hi!', 'conversation' => $conversation->id])
            ->assertJsonPath('result.status', 'social');

        $this->assertSame(0, $conversation->messages()->count());
        $this->assertSame('Private plans', $conversation->fresh()->title);
        $this->assertSame(2, AssistantConversation::query()->count());

        $this->actingAs($cashier)->get(route('assistant.chats.show', $conversation))->assertForbidden();
        $this->delete(route('assistant.chats.destroy', $conversation))->assertForbidden();
        $this->assertModelExists($conversation);
    }

    public function test_chats_older_than_the_retention_window_are_hidden_and_pruned(): void
    {
        $owner = $this->createUser('store_owner');
        $expired = AssistantConversation::factory()->for($owner, 'user')->create(['title' => 'Expired chat', 'last_message_at' => now()->subDays(31)]);
        AssistantMessage::factory()->for($expired, 'conversation')->create();
        $kept = AssistantConversation::factory()->for($owner, 'user')->create(['title' => 'Recent chat', 'last_message_at' => now()->subDays(29)]);

        $this->actingAs($owner)->get(route('assistant.index'))
            ->assertSee('Recent chat')
            ->assertDontSee('Expired chat');
        $this->get(route('assistant.chats.show', $expired))->assertNotFound();

        $this->artisan('model:prune', ['--model' => [AssistantConversation::class]])->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelExists($kept);
        $this->assertDatabaseCount('tbl_assistant_messages', 0);
    }

    private function withoutGemini(): void
    {
        config(['services.gemini.allow_conversation' => false, 'services.gemini.allow_store_data' => false]);
        $this->mock(GeminiClient::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('generateText');
        });
    }

    private function createUser(string $role, ?string $email = null): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.ucfirst(str_replace('_', ' ', $role)),
            'email' => $email ?? $role.'@example.test',
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => $role,
            'profile_image' => '',
            'status' => 'active',
        ]);
    }
}
