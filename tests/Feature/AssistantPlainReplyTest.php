<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantPromptBuilder;
use App\Services\Assistant\AssistantVerifiedFallback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantPlainReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_reply_bubble_shows_double_asterisk_text_in_bold_and_escapes_everything_else(): void
    {
        $view = $this->blade(
            '<x-assistant.reply status="answered" :message="$message" />',
            ['message' => 'You have **3 sales** today <script>alert(1)</script> and **<b>x</b>**.'],
        );

        $view->assertSee('<strong class="font-bold text-slate-900">3 sales</strong>', false);
        $view->assertSee('<strong class="font-bold text-slate-900">&lt;b&gt;x&lt;/b&gt;</strong>', false);
        $view->assertDontSee('<script>', false);
        $view->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_reply_bubble_leaves_unpaired_asterisks_alone(): void
    {
        $this->blade('<x-assistant.reply status="answered" :message="$message" />', ['message' => 'Sale **half open'])
            ->assertSee('Sale **half open', false)
            ->assertDontSee('<strong', false);
    }

    public function test_the_gemini_answer_prompt_asks_for_a_friendly_plain_tone_with_bold_figures(): void
    {
        $prompt = app(AssistantPromptBuilder::class)->build('How are sales?', []);

        $this->assertStringContainsString('friendly helper talking to a shop owner', $prompt['system_instruction']);
        $this->assertStringContainsString('**double asterisks**', $prompt['system_instruction']);
        $this->assertStringContainsString('say unpaid balances, not aggregate', $prompt['system_instruction']);
        $this->assertStringContainsString('peso sign', $prompt['system_instruction']);
    }

    public function test_local_unpaid_answer_uses_everyday_words_and_celebrates_zero(): void
    {
        $fallback = app(AssistantVerifiedFallback::class);
        $sources = [['type' => 'unpaid_summary', 'label' => 'Unpaid balances', 'as_of' => '2026-12-11']];
        $decision = ['intent' => 'unpaid_summary'];

        $some = $fallback->answer($decision, ['unpaid_summary' => ['pending_transaction_count' => 3, 'outstanding_balance' => 4250.0]], $sources);
        $none = $fallback->answer($decision, ['unpaid_summary' => ['pending_transaction_count' => 0, 'outstanding_balance' => 0.0]], $sources);
        $one = $fallback->answer($decision, ['unpaid_summary' => ['pending_transaction_count' => 1, 'outstanding_balance' => 80.5]], $sources);

        $this->assertSame('You have **3 sales with an unpaid balance**, adding up to **₱4,250.00** still to be collected.', $some['message']);
        $this->assertSame('Good news: you have **no unpaid balances** right now.', $none['message']);
        $this->assertSame('You have **1 sale with an unpaid balance**, adding up to **₱80.50** still to be collected.', $one['message']);
        $this->assertStringNotContainsStringIgnoringCase('aggregate', $some['message']);
    }

    public function test_local_list_answers_become_short_bullet_lists_with_bold_names(): void
    {
        $fallback = app(AssistantVerifiedFallback::class);
        $sources = [['type' => 'inventory', 'label' => 'Low-stock products', 'as_of' => '2026-12-11']];

        $answer = $fallback->answer(
            ['intent' => 'low_stock'],
            ['inventory' => ['low_stock_products' => [
                ['product_name' => 'DEMO *Tee*', 'quantity' => 1, 'low_stock_threshold' => 2],
                ['product_name' => 'DEMO Scarf', 'quantity' => 0, 'low_stock_threshold' => 2],
            ]]],
            $sources,
        );

        $this->assertSame("These products are running low:\n- **DEMO Tee**: 1 left\n- **DEMO Scarf**: 0 left", $answer['message']);
    }

    public function test_owner_message_is_a_rounded_pill_without_a_you_label(): void
    {
        $view = $this->blade('<x-assistant.question>How are my sales?</x-assistant.question>');

        $view->assertSee('How are my sales?');
        $view->assertSee('rounded-3xl bg-rose-600', false);
        $view->assertDontSee('>You<', false);
    }

    public function test_maanyag_reply_is_borderless_text_with_a_name_and_only_notes_when_needed(): void
    {
        $answer = $this->blade('<x-assistant.reply status="answered" message="You have **3 sales**." :sources="$sources" />', [
            'sources' => [['type' => 'sales', 'label' => 'Sales summary', 'as_of' => '2026-12-11']],
        ]);
        $answer->assertSee('Maanyag');
        $answer->assertSee('Source: Sales summary · As of 2026-12-11');
        $answer->assertDontSee('border-emerald', false);
        $answer->assertDontSee('Maanyag · Answer');

        $chat = $this->blade('<x-assistant.reply status="general_chat" message="Hello!" />');
        $chat->assertSee('· Just chatting · not from your records');

        $declined = $this->blade('<x-assistant.reply status="declined" message="I can only look at your records." />');
        $declined->assertSee('· Not supported');
        $declined->assertSee('text-amber-700', false);
    }
}
