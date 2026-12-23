<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantSavedReport;
use App\Models\User;
use App\Services\Assistant\AssistantSavedReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Reports the Owner keeps to make again: only options are stored, and every new file has fresh figures.
 */
class AssistantSavedReportTest extends TestCase
{
    use RefreshDatabase;

    private const OPTIONS = [
        'report' => 'custom', 'format' => 'pdf', 'sections' => ['products_sold'], 'period' => 'this_month', 'words' => [], 'channel' => null,
        'compare_with' => 'none', 'with_notes' => false, 'language' => 'en',
    ];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'Asia/Manila'));
        Http::preventStrayRequests();
        config([
            'assistant.share_product_details' => true,
            'assistant.send_store_results_to_gemini' => true,
            'assistant.store_sharing_reviewed' => true,
            'services.gemini.api_key' => 'synthetic-key',
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
        ]);
        $this->owner = $this->user('owner-saved@example.test');
        $this->actingAs($this->owner);
    }

    public function test_a_report_is_saved_from_its_message_without_its_old_notes(): void
    {
        $message = $this->reply($this->owner, [...self::OPTIONS, 'with_notes' => true, 'notes' => ['Synthetic Tote sold 4 pieces.']]);

        foreach ([1, 2] as $click) {
            $this->postJson(route('assistant.saved-reports.store'), ['message' => $message->id])->assertOk()
                ->assertJsonPath('saved_report.name', 'Best sellers, this month, with advice (PDF)')
                ->assertJsonPath('saved_report.question', 'Make my saved report: Best sellers, this month, with advice (PDF)');
        }

        $this->assertArrayNotHasKey('notes', AssistantSavedReport::query()->sole()->options);
        $this->get(route('assistant.chats.show', $message->conversation))->assertOk()
            ->assertSee('Make my saved report: Best sellers, this month, with advice (PDF)')->assertSee('Report saved');
    }

    public function test_a_saved_report_is_made_again_with_the_dates_of_that_day_and_without_gemini(): void
    {
        $saved = AssistantSavedReport::factory()->create(['user_id' => $this->owner->id, 'name' => 'Best sellers, this month (PDF)', 'options' => self::OPTIONS]);
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00:00', 'Asia/Manila'));

        $response = $this->postJson(route('assistant.ask'), ['question' => $saved->question()])->assertOk()
            ->assertJsonPath('result.status', 'answered')
            ->assertJsonPath('result.download_name', 'Best sellers, Jan 1 to 20, 2027')
            ->assertJsonPath('report.is_saved', true);

        Http::assertNothingSent();
        $this->get($response->json('result.download'))->assertOk();
    }

    public function test_the_notes_of_a_saved_report_are_written_again_and_checked(): void
    {
        $saved = AssistantSavedReport::factory()->create(['user_id' => $this->owner->id, 'options' => [...self::OPTIONS, 'sections' => ['sales_totals'], 'with_notes' => true]]);

        foreach (["Total sales are ₱0.00, so post more today.\n- There were 0 sales, so share an old favorite." => true, 'You sold 77 pieces.' => false] as $notes => $isKept) {
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $notes]]]]])]);
            $result = $this->postJson(route('assistant.ask'), ['question' => $saved->question()])->assertOk()->json('result');

            $this->assertSame($isKept, str_contains($result['download'], 'notes='));
            $this->assertSame(! $isKept, str_contains($result['message'], 'I left my written advice out'));
        }
    }

    public function test_a_saved_report_that_no_longer_works_says_so(): void
    {
        $saved = AssistantSavedReport::factory()->create(['user_id' => $this->owner->id, 'options' => [...self::OPTIONS, 'words' => ['gone']]]);

        $this->postJson(route('assistant.ask'), ['question' => $saved->question()])->assertOk()
            ->assertJsonPath('result.status', 'refused')->assertJsonMissingPath('result.download');
    }

    public function test_only_the_own_reports_can_be_saved_made_or_removed(): void
    {
        $other = $this->user('other-owner@example.test');
        $message = $this->reply($other, self::OPTIONS);
        $theirs = AssistantSavedReport::factory()->create(['user_id' => $other->id]);

        $this->postJson(route('assistant.saved-reports.store'), ['message' => $message->id])->assertNotFound();
        $this->deleteJson(route('assistant.saved-reports.destroy', $theirs))->assertNotFound();
        $this->assertNull(app(AssistantSavedReportService::class)->askedFor($this->owner, $theirs->question()));
        $this->get(route('assistant.index'))->assertOk()->assertDontSee($theirs->name);

        $this->actingAs($this->user('cashier-saved@example.test', 'cashier'));
        $this->postJson(route('assistant.saved-reports.store'), ['message' => $message->id])->assertForbidden();
        $this->deleteJson(route('assistant.saved-reports.destroy', $theirs))->assertForbidden();
        $this->assertModelExists($theirs);
    }

    public function test_the_list_has_a_limit_and_a_report_can_be_removed(): void
    {
        $saved = AssistantSavedReport::factory()->count(AssistantSavedReportService::LIMIT)->sequence(fn ($sequence): array => ['options' => [...self::OPTIONS, 'period' => 'month:2026-0'.($sequence->index % 9 + 1)]])->create(['user_id' => $this->owner->id]);
        $message = $this->reply($this->owner, self::OPTIONS);

        $this->postJson(route('assistant.saved-reports.store'), ['message' => $message->id])->assertUnprocessable()->assertJsonPath('message', 'You can keep 10 saved reports. Remove one first.');
        $this->delete(route('assistant.saved-reports.destroy', $saved->first()))->assertRedirect();
        $this->assertModelMissing($saved->first());
        $this->postJson(route('assistant.saved-reports.store'), ['message' => $message->id])->assertOk();
    }

    /** @param array<string, mixed> $options */
    private function reply(User $owner, array $options): AssistantMessage
    {
        return AssistantMessage::factory()->fromMaanyag('answered')->create([
            'assistant_conversation_id' => AssistantConversation::factory()->create(['user_id' => $owner->id])->id,
            'download' => ['url' => '/assistant/custom-report?format=pdf', 'name' => 'Best sellers, Dec 1 to 14, 2026', 'type' => 'PDF', 'options' => $options],
        ]);
    }

    private function user(string $email, string $role = 'store_owner'): User
    {
        return User::query()->create([
            'name' => 'Synthetic user', 'email' => $email, 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role, 'profile_image' => '', 'status' => 'active',
        ]);
    }
}
