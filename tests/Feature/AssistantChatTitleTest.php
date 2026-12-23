<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\SalesTransaction;
use App\Models\User;
use App\Services\Assistant\AssistantChatTitleService;
use App\Services\Assistant\AssistantSavedChatService;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class AssistantChatTitleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowSharing(true);
        $this->owner = $this->makeUser('store_owner', 'owner@example.test');
    }

    private function allowSharing(bool $isAllowed): void
    {
        config([
            'assistant.share_product_details' => $isAllowed,
            'assistant.send_store_results_to_gemini' => $isAllowed,
            'assistant.store_sharing_reviewed' => $isAllowed,
            'services.gemini.allow_conversation' => $isAllowed,
            'services.gemini.allow_store_data' => $isAllowed,
        ]);
    }

    private function makeUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic Person',
            'email' => $email,
            'password' => 'synthetic-password',
            'phone' => '0000000000',
            'address' => 'Synthetic address',
            'role' => $role,
            'profile_image' => '',
            'status' => 'active',
        ]);
    }

    /** A chat saved through the real service, with one answered turn per question. */
    private function makeChat(string ...$questions): AssistantConversation
    {
        $chat = null;

        foreach ($questions as $question) {
            $chat = app(AssistantSavedChatService::class)->record($this->owner, $chat, $question, ['status' => 'general_chat', 'message' => 'Synthetic reply worth ₱999.00.'], false, null);
        }

        return $chat->refresh();
    }

    private function geminiTitles(string $title, ?string &$prompt = null): void
    {
        $this->mock(GeminiClient::class, function (MockInterface $mock) use ($title, &$prompt): void {
            $mock->shouldReceive('generateText')->once()->andReturnUsing(function (string $text) use ($title, &$prompt): string {
                $prompt = $text;

                return json_encode(['title' => $title]);
            });
        });
    }

    private function geminiIsNotAsked(): void
    {
        $this->mock(GeminiClient::class, fn (MockInterface $mock) => $mock->shouldNotReceive('generateText'));
    }

    #[TestWith(['Hi Maanyag, any quick tip to arrange a clothes rack?', 'Any quick tip to arrange a clothes rack?'])]
    #[TestWith(['Good morning! Hello Maanyag! what sells best', 'What sells best'])]
    #[TestWith(['Maayong buntag Maanyag, pila akong halin karon?', 'Pila akong halin karon?'])]
    #[TestWith(['Maanyag, make a report', 'Make a report'])]
    #[TestWith(['Hiring tips for a small store', 'Hiring tips for a small store'])]
    #[TestWith(['Kumusta ang halin karon?', 'Kumusta ang halin karon?'])]
    #[TestWith(['Maanyag thrift store caption', 'Maanyag thrift store caption'])]
    #[TestWith(['Hey', 'New chat'])]
    #[TestWith(['Hi Maanyag! Kumusta ka?', 'New chat'])]
    #[TestWith(['Maayong gabii Maanyag', 'New chat'])]
    public function test_plain_title_leaves_out_the_greeting(string $question, string $title): void
    {
        $this->assertSame($title, AssistantChatTitleService::plainTitle($question));
    }

    public function test_a_new_chat_is_named_after_its_topic_from_the_question_alone(): void
    {
        $this->geminiTitles(' "Clothes Rack Tips." ', $prompt);
        $chat = $this->makeChat('Hi Maanyag, any quick tip to arrange a clothes rack?');

        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))
            ->assertOk()
            ->assertExactJson(['conversation' => ['id' => $chat->id, 'title' => 'Clothes Rack Tips']]);

        $this->assertSame('Hi Maanyag, any quick tip to arrange a clothes rack?', $prompt);
        $this->assertSame('Clothes Rack Tips', $chat->refresh()->title);

        // Named once: asking again neither changes it nor calls Gemini.
        $this->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'Clothes Rack Tips');
    }

    public function test_a_greeting_waits_for_the_first_real_question(): void
    {
        $chat = $this->makeChat('Hey');
        $titles = app(AssistantChatTitleService::class);
        $this->assertSame('New chat', $chat->title);
        $this->assertNull($titles->questionFor($chat));

        $chat = app(AssistantSavedChatService::class)->record($this->owner, $chat, 'What sells best?', ['status' => 'answered', 'message' => 'Synthetic.'], false, null);
        $this->assertSame('What sells best?', $chat->title);
        $this->assertSame('What sells best?', $titles->questionFor($chat));
    }

    public function test_a_chat_the_owner_named_is_left_alone(): void
    {
        $this->geminiIsNotAsked();
        $chat = $this->makeChat('What sells best?');
        $this->actingAs($this->owner)->patchJson(route('assistant.chats.update', $chat), ['title' => 'My own name'])->assertOk();

        $this->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'My own name');
    }

    public function test_a_rename_made_while_the_title_is_on_its_way_wins(): void
    {
        $chat = $this->makeChat('What sells best?');
        $this->mock(GeminiClient::class, function (MockInterface $mock) use ($chat): void {
            $mock->shouldReceive('generateText')->once()->andReturnUsing(function () use ($chat): string {
                AssistantConversation::query()->whereKey($chat->id)->update(['title' => 'My own name']);

                return '{"title":"Best Sellers"}';
            });
        });

        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'My own name');
    }

    #[TestWith([''])]
    #[TestWith(['Order Of [private person]'])]
    #[TestWith(['This Is A Very Long Title That Says Far Too Much'])]
    #[TestWith(['Utang Of Zenaida Fictional'])]
    public function test_a_title_that_breaks_the_rules_is_not_used(string $badTitle): void
    {
        SalesTransaction::query()->create([
            'transaction_no' => 'TITLE-1', 'sale_type' => 'walk_in', 'online_platform' => '', 'customer_name' => 'Zenaida Fictional',
            'total_amount' => 10, 'payment_status' => 'unpaid', 'recorded_by' => $this->owner->id, 'transaction_date' => now(),
        ]);
        $this->geminiTitles($badTitle);
        $chat = $this->makeChat('Hi, what sells best?');

        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'What sells best?');
    }

    public function test_the_plain_title_stays_when_gemini_fails_and_tries_stop(): void
    {
        $this->mock(GeminiClient::class, fn (MockInterface $mock) => $mock->shouldReceive('generateText')->once()->andThrow(new RuntimeException('Busy.')));
        $chat = $this->makeChat('Hi Maanyag, what sells best?');

        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))->assertOk()->assertJsonPath('conversation.title', 'What sells best?');

        $titles = app(AssistantChatTitleService::class);
        $this->assertNotNull($titles->questionFor($chat));
        $this->assertNull($titles->questionFor($this->makeChat('What sells best?', 'And last week?', 'And today?', 'Thanks')));
    }

    public function test_nothing_is_sent_without_sharing_or_for_old_chats(): void
    {
        $this->geminiIsNotAsked();
        $chat = $this->makeChat('What sells best?');
        $this->allowSharing(false);
        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'What sells best?');

        $this->allowSharing(true);
        $chat->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'What sells best?');
    }

    public function test_private_details_never_reach_gemini(): void
    {
        $this->geminiTitles('Follow Up Message', $prompt);
        $chat = $this->makeChat('Write a follow up text for 09171234567');

        $this->actingAs($this->owner)->postJson(route('assistant.chats.title', $chat))->assertJsonPath('conversation.title', 'Follow Up Message');
        $this->assertStringNotContainsString('0917', $prompt);
    }

    public function test_only_the_owner_of_the_chat_can_ask_for_its_title(): void
    {
        $this->geminiIsNotAsked();
        $chat = $this->makeChat('What sells best?');

        $this->actingAs($this->makeUser('store_owner', 'other@example.test'))->postJson(route('assistant.chats.title', $chat))->assertNotFound();
        $this->actingAs($this->makeUser('cashier', 'cashier@example.test'))->postJson(route('assistant.chats.title', $chat))->assertForbidden();
    }
}
