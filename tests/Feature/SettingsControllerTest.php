<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\Category;
use App\Models\User;
use App\Services\StoreSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_cashier_saves_personal_settings_and_every_page_follows_them(): void
    {
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $colleague = $this->createUser('cashier', 'colleague@example.test');

        $this->actingAs($cashier)->get(route('profile.show'))->assertOk()
            ->assertSee('href="'.route('profile.settings.edit').'" aria-label="Settings"', false);
        $this->get(route('profile.settings.edit'))->assertOk()
            ->assertSee('Theme')->assertSee('Text size')->assertSee('Fewer animations')
            ->assertDontSee('Reports open on')->assertDontSee('Maanyag chats')->assertDontSee('Receipt message')->assertDontSee('Low-stock alert');

        $this->patch(route('profile.settings.update'), ['theme' => 'dark', 'text_size' => 'large', 'reduce_motion' => '1'])
            ->assertRedirect(route('profile.settings.edit'))->assertSessionHasNoErrors();

        $this->get(route('sales.create'))->assertOk()
            ->assertSee('data-text-size="large"', false)->assertSee('data-motion="reduce"', false)
            ->assertSee('data-scheme="dark"', false);
        $this->actingAs($colleague)->get(route('sales.create'))->assertOk()
            ->assertDontSee('data-text-size="large"', false)->assertDontSee('data-motion="reduce"', false)
            ->assertSee('data-theme="light"', false)->assertSee('data-scheme="light"', false);
    }

    public function test_the_app_starts_light_and_follows_the_device_only_when_chosen(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('data-scheme="light"', false);

        $this->actingAs($this->createUser('store_owner', 'light-owner@example.test'));
        $this->get(route('profile.settings.edit'))->assertSee('data-theme="light"', false)->assertSee('data-scheme="light"', false);

        $this->saveSettings(['theme' => 'device'])->assertSessionHasNoErrors();
        $this->get(route('profile.settings.edit'))->assertSee('data-theme="device"', false)->assertDontSee('data-scheme=', false);
    }

    public function test_owner_only_choices_sent_by_a_cashier_are_ignored(): void
    {
        $cashier = $this->createUser('cashier', 'cashier@example.test');

        $this->actingAs($cashier)->patch(route('profile.settings.update'), [
            'theme' => 'light', 'text_size' => 'normal', 'reduce_motion' => '0', 'report_period' => 'yearly', 'role' => 'store_owner',
        ])->assertRedirect(route('profile.settings.edit'));

        $this->assertSame(['theme' => 'light', 'text_size' => 'normal', 'reduce_motion' => false], $cashier->fresh()->preferences);
        $this->assertSame('cashier', $cashier->fresh()->role);
    }

    public function test_unknown_choices_are_rejected(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        $this->actingAs($owner)->patch(route('profile.settings.update'), [
            'theme' => 'purple', 'text_size' => 'huge', 'reduce_motion' => 'maybe', 'report_period' => 'hourly',
        ])->assertSessionHasErrors(['theme', 'text_size', 'reduce_motion', 'report_period']);

        $this->assertNull($owner->fresh()->preferences);
    }

    public function test_the_report_period_choice_changes_how_reports_open(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        $this->actingAs($owner)->get(route('reports.index'))->assertViewHas('period', 'daily');

        $this->saveSettings(['report_period' => 'monthly'])->assertSessionHasNoErrors();

        $this->get(route('reports.index'))->assertViewHas('period', 'monthly');
        $this->get(route('reports.index', ['period' => 'weekly']))->assertViewHas('period', 'weekly');
    }

    public function test_devices_are_listed_and_others_are_signed_out_only_with_the_password(): void
    {
        config(['session.driver' => 'database']);
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $this->storeSession($cashier, 'other-device', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36');
        $this->storeSession($owner, 'owner-device', 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0 Safari/537.36 Edg/140.0');
        $this->storeSession($cashier, 'expired-device', 'Mozilla/5.0 (iPhone) Safari/604.1', now()->subDays(2)->getTimestamp());

        $this->actingAs($cashier)->get(route('profile.settings.edit'))->assertOk()
            ->assertSee('Chrome on Android')->assertDontSee('Edge on Windows')->assertDontSee('Safari on iPhone');

        $this->delete(route('profile.sessions.destroy'), ['current_password' => 'wrong-password-1'])
            ->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('sessions', ['id' => 'other-device']);

        $this->delete(route('profile.sessions.destroy'), ['current_password' => 'synthetic-password-123'])
            ->assertRedirect(route('profile.settings.edit'))->assertSessionHas('status', 'Your other devices were logged out.');
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertDatabaseHas('sessions', ['id' => 'owner-device']);
        $this->get(route('sales.create'))->assertOk();
    }

    public function test_an_owner_deletes_only_their_own_saved_chats(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $otherOwner = $this->createUser('store_owner', 'other@example.test');

        foreach ([$owner, $owner, $otherOwner] as $user) {
            AssistantConversation::query()->create(['user_id' => $user->id, 'title' => 'Synthetic chat', 'last_message_at' => now()]);
        }

        $this->actingAs($owner)->get(route('profile.settings.edit'))->assertSee('2 saved.');
        $this->delete(route('assistant.chats.clear'))->assertRedirect(route('profile.settings.edit'));

        $this->assertSame([$otherOwner->id], AssistantConversation::query()->pluck('user_id')->all());
    }

    public function test_store_settings_fill_new_products_and_receipts_and_are_recorded(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        Category::query()->create(['category_name' => 'Synthetic tops', 'status' => 'active']);

        $this->actingAs($owner)->get(route('products.create'))->assertOk()->assertSee('name="low_stock_threshold" value=""', false);

        $this->saveSettings(['default_low_stock_threshold' => '3', 'receipt_message' => 'See you <again>!'])
            ->assertRedirect(route('profile.settings.edit'))->assertSessionHas('status', 'Settings saved.');

        $this->get(route('products.create'))->assertSee('name="low_stock_threshold" value="3"', false);
        $this->assertSame('See you <again>!', app(StoreSettingsService::class)->receiptMessage());
        $this->assertDatabaseCount('tbl_store_activity_events', 2);

        $this->saveSettings(['default_low_stock_threshold' => '3', 'receipt_message' => 'See you <again>!'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tbl_store_activity_events', 2);

        $this->saveSettings(['default_low_stock_threshold' => '', 'receipt_message' => ''])->assertSessionHasNoErrors();
        $this->assertNull(app(StoreSettingsService::class)->defaultLowStockThreshold());
        $this->assertSame('Thank you for shopping with us!', app(StoreSettingsService::class)->receiptMessage());
    }

    public function test_a_cashier_cannot_change_store_settings(): void
    {
        $cashier = $this->createUser('cashier', 'cashier@example.test');

        $this->actingAs($cashier);
        $this->saveSettings(['default_low_stock_threshold' => '9', 'receipt_message' => 'Changed'])->assertSessionHasNoErrors();
        $this->delete(route('assistant.chats.clear'))->assertForbidden();

        $this->assertDatabaseCount('tbl_store_settings', 0);
    }

    public function test_one_wrong_value_saves_nothing(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        $this->actingAs($owner);
        $this->saveSettings(['text_size' => 'large', 'default_low_stock_threshold' => '-1'])->assertSessionHasErrors('default_low_stock_threshold');

        $this->assertNull($owner->fresh()->preferences);
        $this->assertDatabaseCount('tbl_store_settings', 0);
    }

    /**
     * @param  array<string, string>  $changes
     */
    private function saveSettings(array $changes): TestResponse
    {
        return $this->patch(route('profile.settings.update'), [
            'theme' => 'device', 'text_size' => 'normal', 'reduce_motion' => '0', 'report_period' => 'daily',
            'default_low_stock_threshold' => '', 'receipt_message' => '', 'clear_customer_details' => 'off', ...$changes,
        ]);
    }

    private function storeSession(User $user, string $id, string $userAgent, ?int $lastActivity = null): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => $userAgent, 'payload' => '', 'last_activity' => $lastActivity ?? now()->getTimestamp(),
        ]);
    }

    private function createUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
