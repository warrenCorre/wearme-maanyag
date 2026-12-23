<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ProfileVerificationCode;
use App\Providers\AppServiceProvider;
use App\Services\Assistant\AssistantAnswerService;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Mockery\MockInterface;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deactivated_cashier_is_signed_out_on_the_next_request(): void
    {
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->actingAs($cashier)->get(route('sales.create'))->assertOk();

        $cashier->update(['status' => 'inactive']);

        $this->get(route('sales.create'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_deactivated_account_cannot_keep_using_the_profile_page(): void
    {
        $cashier = $this->createUser('cashier', 'cashier@example.test', 'inactive');

        $this->actingAs($cashier)->get(route('profile.show'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivating_a_cashier_removes_their_stored_sessions(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->storeSessionFor($cashier, 'cashier-session');
        $this->storeSessionFor($owner, 'owner-session');

        $this->actingAs($owner)->patch(route('cashiers.status', $cashier))->assertRedirect(route('cashiers.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'cashier-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'owner-session']);
    }

    public function test_changing_a_cashier_password_removes_their_stored_sessions(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->storeSessionFor($cashier, 'cashier-session');

        $this->actingAs($owner)->put(route('cashiers.update', $cashier), [
            'name' => $cashier->name, 'email' => $cashier->email,
            'phone' => $cashier->phone, 'address' => $cashier->address,
            'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertRedirect(route('cashiers.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'cashier-session']);
    }

    public function test_editing_cashier_details_without_a_password_keeps_their_session(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->storeSessionFor($cashier, 'cashier-session');

        $this->actingAs($owner)->put(route('cashiers.update', $cashier), [
            'name' => 'Renamed Cashier', 'email' => $cashier->email,
            'phone' => $cashier->phone, 'address' => $cashier->address,
        ])->assertRedirect(route('cashiers.index'));

        $this->assertDatabaseHas('sessions', ['id' => 'cashier-session']);
    }

    public function test_logout_asks_first_for_both_roles_and_still_ends_the_session(): void
    {
        foreach (['store_owner' => 'owner@example.test', 'cashier' => 'cashier@example.test'] as $role => $email) {
            $user = $this->createUser($role, $email);

            $this->actingAs($user)->get(route('profile.show'))
                ->assertOk()
                ->assertSee('action="'.route('logout').'"', false)
                ->assertSee('data-confirm-title="Log out of Wear Me Maanyag?"', false)
                ->assertSee('data-confirm-label="Logout"', false);

            $this->actingAs($user)->withSession(['kept' => 'until logout'])
                ->post(route('logout'))
                ->assertRedirect(route('login'))
                ->assertSessionMissing('kept');
            $this->assertGuest();
        }
    }

    public function test_data_entry_pages_warn_before_unsaved_work_is_lost(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        foreach (['sales.create', 'unpaid.create', 'products.create', 'cashiers.create', 'profile.edit'] as $page) {
            $this->actingAs($owner)->get(route($page))->assertOk()->assertSee('data-guard-unsaved', false);
        }
    }

    public function test_changing_email_or_password_needs_the_current_password(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        foreach (['email', 'password'] as $purpose) {
            foreach (['' => 'Enter your current password to change your email or password.', 'wrong-password-1' => 'This is not your current password.'] as $given => $message) {
                $this->actingAs($owner)->post(route('profile.verification.send', $purpose), [
                    'new_email' => 'new@example.test', 'current_password' => $given,
                ])->assertSessionHasErrors(['current_password' => $message]);
            }
        }

        $this->assertSame('owner@example.test', $owner->fresh()->email);
        $this->assertTrue(Hash::check('synthetic-password-123', $owner->fresh()->password));
    }

    public function test_every_form_keeps_its_buttons_inside_the_card_it_saves(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        foreach (['profile.edit', 'cashiers.create', 'products.create'] as $page) {
            $html = $this->actingAs($owner)->get(route($page))->assertOk()->getContent();
            $form = Str::of($html)->after('data-guard-unsaved')->before('</form>')->toString();
            $afterSave = Str::afterLast($form, 'Save');

            $this->assertStringContainsString('border-t border-rose-100 pt-5', $form, $page);
            $this->assertSame(str_contains($form, '<section'), str_contains($afterSave, '</section>'), $page);
        }
    }

    public function test_a_new_password_signs_out_the_accounts_other_devices_only(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');
        $this->storeSessionFor($owner, 'owner-other-device');
        $this->storeSessionFor($cashier, 'cashier-session');

        config(['mail.default' => 'smtp']);
        Notification::fake();
        $this->actingAs($owner)->post(route('profile.verification.send', 'password'), [
            'current_password' => 'synthetic-password-123',
        ])->assertSessionHasNoErrors();
        $this->withCookie(config('session.cookie'), session()->getId())->patch(route('profile.verification.confirm', 'password'), [
            'code' => Notification::sent(new AnonymousNotifiable, ProfileVerificationCode::class)->sole()->code,
            'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertRedirect(route('profile.show'))
            ->assertSessionHas('status', 'Profile updated. Your other signed-in devices were logged out.');

        $this->assertDatabaseMissing('sessions', ['id' => 'owner-other-device']);
        $this->assertDatabaseHas('sessions', ['id' => 'cashier-session']);
        $this->get(route('profile.show'))->assertOk();
    }

    public function test_correcting_a_name_needs_no_password_and_keeps_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $this->storeSessionFor($owner, 'owner-other-device');

        $this->actingAs($owner)->patch(route('profile.update'), [
            'name' => 'Renamed Owner', 'email' => $owner->email,
        ])->assertRedirect(route('profile.show'))->assertSessionHasNoErrors();

        $this->assertSame('Renamed Owner', $owner->fresh()->name);
        $this->assertDatabaseHas('sessions', ['id' => 'owner-other-device']);
    }

    public function test_resetting_a_forgotten_password_signs_the_account_out_everywhere(): void
    {
        config(['session.driver' => 'database']);
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $this->storeSessionFor($owner, 'owner-session');

        $this->post(route('password.update'), [
            'token' => Password::createToken($owner), 'email' => $owner->email,
            'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertRedirect(route('password.changed'));

        $this->assertDatabaseMissing('sessions', ['id' => 'owner-session']);
    }

    public function test_login_does_not_reveal_an_inactive_account_without_the_right_password(): void
    {
        $this->createUser('cashier', 'cashier@example.test', 'inactive');

        $this->from(route('login'))->post(route('login.authenticate'), [
            'email' => 'cashier@example.test', 'password' => 'wrong-password-1',
        ])->assertSessionHasErrors(['email' => 'Invalid email or password.']);

        $this->from(route('login'))->post(route('login.authenticate'), [
            'email' => 'cashier@example.test', 'password' => 'synthetic-password-123',
        ])->assertSessionHasErrors(['email' => 'Your account is inactive.']);
        $this->assertGuest();
    }

    public function test_settings_are_grouped_and_one_save_bar_belongs_to_their_form(): void
    {
        $save = 'type="submit"[^>]*form="settings-form"|form="settings-form"[^>]*type="submit"';

        foreach (['store_owner' => ['Look', 'Store', 'Account', 'Tools'], 'cashier' => ['Look', 'Account', 'More']] as $role => $titles) {
            $page = $this->actingAs($this->createUser($role, $role.'@example.test'))->get(route('profile.settings.edit'))->assertOk()->getContent();
            preg_match_all('/<h2[^>]*id="settings-[^>]*>([^<]*)</', $page, $found);

            $this->assertSame($titles, $found[1]);
            $this->assertSame(1, preg_match_all('/<button[^>]*(?:'.$save.')/', $page));
            $this->assertStringContainsString('<form class="space-y-8" id="settings-form"', $page);
        }
    }

    public function test_the_cashier_form_lists_what_a_new_password_needs(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');

        foreach ([route('cashiers.create'), route('cashiers.edit', $cashier)] as $form) {
            $this->actingAs($owner)->get($form)->assertOk()
                ->assertSeeInOrder(['data-password-new data-password-strength', 'data-password-rules', '10+ characters', 'data-password-match="password"'], false);
        }
    }

    public function test_a_leaked_password_is_refused_in_plain_words(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        PasswordRule::defaults(fn (): PasswordRule => PasswordRule::min(10)->letters()->numbers()->uncompromised());
        $this->mock(UncompromisedVerifier::class)->shouldReceive('verify')->once()->andReturnFalse();

        $this->post(route('password.update'), [
            'token' => Password::createToken($owner), 'email' => $owner->email,
            'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertSessionHasErrors(['password' => 'The given password has appeared in a data leak. Please choose a different password.']);
    }

    public function test_new_passwords_need_ten_characters_with_letters_and_numbers(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');

        foreach (['short1', 'onlyletterspassword', '12345678901'] as $weak) {
            $this->actingAs($owner)->from(route('cashiers.create'))->post(route('cashiers.store'), [
                'name' => 'New Cashier', 'email' => 'new@example.test', 'phone' => '0000000000',
                'address' => 'Synthetic address', 'password' => $weak, 'password_confirmation' => $weak,
            ])->assertSessionHasErrors('password');
        }

        $this->actingAs($owner)->post(route('cashiers.store'), [
            'name' => 'New Cashier', 'email' => 'new@example.test', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'password' => 'Strong-pass-2026', 'password_confirmation' => 'Strong-pass-2026',
        ])->assertRedirect(route('cashiers.index'));
    }

    public function test_the_assistant_is_rate_limited_per_owner_with_a_friendly_reply(): void
    {
        $this->mock(AssistantAnswerService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('answer')->andReturn(['status' => 'social', 'message' => 'Hi!']);
        });
        config(['assistant.questions_per_minute' => 10]);
        $owner = $this->createUser('store_owner', 'owner@example.test');

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'hi'])->assertOk();
        }

        $this->actingAs($owner)->postJson(route('assistant.ask'), ['question' => 'hi'])
            ->assertStatus(429)
            ->assertJsonPath('result.status', 'unavailable')
            ->assertJsonPath('result.message', AppServiceProvider::ASSISTANT_LIMIT_MESSAGE);
    }

    private function storeSessionFor(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'synthetic', 'payload' => '', 'last_activity' => now()->timestamp,
        ]);
    }

    private function createUser(string $role, string $email, string $status = 'active'): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => $status,
        ]);
    }
}
